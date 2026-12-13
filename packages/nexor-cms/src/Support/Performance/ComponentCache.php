<?php

namespace Nexor\Cms\Support\Performance;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Nexor\Cms\Models\Setting;
use Nexor\Cms\Support\RequestCache;
use Throwable;

/**
 * Кеш выборок для компонентов сайта — как «кеширование компонентов» в Битриксе.
 *
 * Кешируется не готовый HTML, а данные из `InfoBlockService`: в вёрстке карточек
 * живут кнопки корзины и формы, у каждого посетителя свои, — их всегда рисует
 * шаблон заново. Дорогая часть — запросы к базе — берётся из кеша.
 *
 * Сброс — по версии: любая запись в таблицы инфоблоков и каталога меняет
 * версию, и все прежние записи кеша становятся ненужными. Запись ловится на
 * уровне запросов к базе, поэтому сброс не обойти ни импортом, ни массовым
 * обновлением, ни восстановлением из копии.
 */
class ComponentCache
{
    public const VERSION_KEY = 'nexor.components.version';

    public const PREFIX = 'nexor.components.';

    /** Таблицы, запись в которые меняет то, что показывают компоненты. */
    public const WATCHED = ['iblock', 'catalog_products'];

    /** @var array<int, int|null> Время жизни, заданное компонентом `cache="…"`. */
    protected static array $overrides = [];

    public static function enabled(): bool
    {
        if (self::$overrides !== [] && end(self::$overrides) === 0) {
            return false;
        }

        try {
            return (bool) Setting::get('cache.components', false) && self::ttl() > 0;
        } catch (Throwable) {
            // Таблицы настроек ещё нет — кешировать не из чего.
            return false;
        }
    }

    public static function ttl(): int
    {
        $override = self::$overrides === [] ? null : end(self::$overrides);

        return max(0, (int) ($override ?? Setting::get('cache.components_ttl', 3600)));
    }

    /**
     * Выполняет `$callback` с временем жизни компонента. null — как в настройках.
     */
    public static function within(?int $ttl, Closure $callback): mixed
    {
        self::$overrides[] = $ttl;

        try {
            return $callback();
        } finally {
            array_pop(self::$overrides);
        }
    }

    /**
     * Результат выборки из кеша или из базы.
     *
     * @param  array<int, mixed>  $arguments
     * @param  bool  $paginated  Ответ может быть страницей списка — номер страницы входит в ключ.
     */
    public static function remember(string $method, array $arguments, Closure $callback, bool $paginated = false): mixed
    {
        if (! self::enabled()) {
            return $callback();
        }

        try {
            $key = self::PREFIX.self::version().'.'.md5($method.serialize($arguments)
                .($paginated ? '|'.Paginator::resolveCurrentPage() : ''));
        } catch (Throwable) {
            // В аргументах замыкание или что-то несериализуемое — без кеша.
            return $callback();
        }

        $stored = self::store()->get($key);

        if (is_string($stored) && ($restored = self::restore($stored)) !== null) {
            return self::unpack($restored[0]);
        }

        $value = $callback();

        try {
            if (($payload = self::serialize(self::pack($value))) !== null) {
                self::store()->put($key, $payload, self::ttl());
            }
        } catch (Throwable) {
            // Не сериализуется — отдадим без кеша, страница от этого не ломается.
        }

        return $value;
    }

    /**
     * Данные строкой: хранилище Laravel 13 по умолчанию не восстанавливает
     * объекты (`cache.serializable_classes`), а модели — объекты. Разрешаем
     * только свои классы, коллекции и даты; в чём-то другом — не кешируем.
     */
    protected static function serialize(mixed $value): ?string
    {
        $payload = serialize([$value]);

        foreach (self::classesIn($payload) as $class) {
            if (! self::allowed($class)) {
                return null;
            }
        }

        return $payload;
    }

    /**
     * @return array{0: mixed}|null null — запись повреждена или в ней чужой класс.
     */
    protected static function restore(string $payload): ?array
    {
        $classes = self::classesIn($payload);

        foreach ($classes as $class) {
            if (! self::allowed($class)) {
                return null;
            }
        }

        $value = @unserialize($payload, ['allowed_classes' => $classes]);

        return is_array($value) && array_key_exists(0, $value) ? $value : null;
    }

    /**
     * @return array<int, string>
     */
    protected static function classesIn(string $payload): array
    {
        preg_match_all('/(?:^|[;{}])[OCE]:\d+:"([^"]+?)(?::[^"]*)?"/', $payload, $matches);

        return array_values(array_unique($matches[1]));
    }

    protected static function allowed(string $class): bool
    {
        foreach (['Nexor\\', 'App\\Models\\', 'Carbon\\', 'Illuminate\\Support\\Carbon', 'Illuminate\\Database\\Eloquent\\Collection', 'Illuminate\\Database\\Eloquent\\Relations\\Pivot', 'Illuminate\\Support\\Collection'] as $prefix) {
            if ($class === rtrim($prefix, '\\') || str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Все записи кеша компонентов устаревают разом.
     */
    public static function flush(): void
    {
        RequestCache::store()->forever(self::VERSION_KEY, Str::random(12));
    }

    /**
     * Сбрасывает кеш, если запрос записал что-то в таблицы инфоблоков.
     */
    public static function watch(QueryExecuted $query): void
    {
        $table = self::writtenTable($query->sql);

        if ($table === null) {
            return;
        }

        foreach (self::WATCHED as $prefix) {
            if (str_starts_with($table, $query->connection->getTablePrefix().$prefix)) {
                self::flush();

                return;
            }
        }
    }

    /**
     * Таблица, в которую пишет запрос; null — запрос ничего не меняет.
     *
     * Счётчик просмотров элемента пишется на каждый показ страницы — его
     * пропускаем, иначе кеш сбрасывался бы от каждого посетителя.
     */
    public static function writtenTable(string $sql): ?string
    {
        $sql = ltrim($sql);

        if (! preg_match('/^(?:insert\s+(?:or\s+\w+\s+)?into|replace\s+into|update|delete\s+from|truncate(?:\s+table)?|drop\s+table(?:\s+if\s+exists)?|alter\s+table|create\s+table(?:\s+if\s+not\s+exists)?)\s+[`"\[]?([\w.]+)/i', $sql, $match)) {
            return null;
        }

        $table = strtolower(substr((string) strrchr('.'.$match[1], '.'), 1));

        if (preg_match('/^update\s+[`"\[]?[\w.]*iblock_elements[`"\]]?\s+set\s+[`"\[]?views[`"\]]?\s*=\s*[`"\[]?views[`"\]]?\s*\+\s*1\b/i', $sql)) {
            return null;
        }

        return $table;
    }

    /**
     * Сколько записей и места занимает кеш компонентов — только для хранилищ,
     * где это видно без обхода всего кеша (база).
     *
     * @return array{entries: int|null}
     */
    public static function stats(): array
    {
        return ['entries' => DataCaches::countByPrefix(self::PREFIX)];
    }

    protected static function version(): string
    {
        $version = RequestCache::store()->get(self::VERSION_KEY);

        if (! is_string($version) || $version === '') {
            $version = Str::random(12);
            RequestCache::store()->forever(self::VERSION_KEY, $version);
        }

        return $version;
    }

    protected static function store(): Repository
    {
        return Cache::store();
    }

    /**
     * Страница списка хранится без адреса: ссылки постраничной навигации
     * строятся от адреса того, кто её открыл, а не того, кто положил в кеш.
     */
    protected static function pack(mixed $value): mixed
    {
        if ($value instanceof LengthAwarePaginator) {
            return [
                '__nexor_page' => true,
                'items' => $value->getCollection(),
                'total' => $value->total(),
                'per_page' => $value->perPage(),
                'current_page' => $value->currentPage(),
                'page_name' => $value->getPageName(),
            ];
        }

        return $value;
    }

    protected static function unpack(mixed $value): mixed
    {
        if (! is_array($value) || ! ($value['__nexor_page'] ?? false)) {
            return $value;
        }

        return (new LengthAwarePaginator(
            $value['items'],
            $value['total'],
            $value['per_page'],
            $value['current_page'],
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => $value['page_name']],
        ))->withQueryString();
    }
}
