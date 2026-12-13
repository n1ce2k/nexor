<?php

namespace Nexor\Cms\Support\Performance;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Nexor\Cms\Models\Setting;
use Nexor\Cms\Support\ContentBlocks;
use Nexor\Cms\Support\Install;
use Nexor\Cms\Support\MenuResolver;
use Nexor\Cms\Support\RequestCache;
use RuntimeException;
use Throwable;

/**
 * Кеш данных CMS: что лежит в кеше приложения и как это сбросить.
 *
 * Модули добавляют свои записи через `register()` — например, магазин свои
 * тарифы доставки.
 */
class DataCaches
{
    /** @var array<string, array{label: string, hint: string, clear: Closure}> */
    protected static array $extra = [];

    /**
     * @param  Closure(): void  $clear
     */
    public static function register(string $code, string $label, string $hint, Closure $clear): void
    {
        self::$extra[$code] = ['label' => $label, 'hint' => $hint, 'clear' => $clear];
    }

    /**
     * @return array<string, array{label: string, hint: string, clear: Closure}>
     */
    public static function all(): array
    {
        return [
            'components' => [
                'label' => 'Компоненты сайта',
                'hint' => 'Выборки списков, разделов и карточек. Сбрасывается сам при любой правке инфоблоков.',
                'clear' => fn () => ComponentCache::flush(),
            ],
            'settings' => [
                'label' => 'Настройки сайта',
                'hint' => 'Сбрасывается сам при сохранении настроек.',
                'clear' => fn () => RequestCache::store()->forget(Setting::CACHE_KEY),
            ],
            'content' => [
                'label' => 'Блоки на страницах',
                'hint' => 'Тексты и картинки, правленые прямо на сайте.',
                'clear' => fn () => ContentBlocks::forgetCache(),
            ],
            'menus' => [
                'label' => 'Меню',
                'hint' => 'Собранные деревья меню.',
                'clear' => fn () => MenuResolver::forget(),
            ],
            'license' => [
                'label' => 'Привязка лицензии',
                'hint' => 'Домен, к которому привязана база.',
                'clear' => fn () => Install::flush(),
            ],
        ] + self::$extra;
    }

    public static function clear(string $code): void
    {
        $cache = self::all()[$code] ?? throw new RuntimeException('Неизвестный кеш: '.$code.'.');

        ($cache['clear'])();
    }

    /**
     * Весь кеш приложения. Сессии здесь не живут — никого не разлогинит,
     * если только сессии не хранятся в самом кеше.
     */
    public static function flushAll(): void
    {
        Cache::flush();
        ComponentCache::flush();
    }

    /**
     * Где лежит кеш, сколько записей и места занимает.
     *
     * @return array{driver: string, entries: int|null, expired: int|null, bytes: int|null}
     */
    public static function stats(): array
    {
        $driver = (string) config('cache.stores.'.config('cache.default').'.driver', config('cache.default'));
        $stats = ['driver' => $driver, 'entries' => null, 'expired' => null, 'bytes' => null];

        try {
            if ($driver === 'database') {
                $table = self::table();
                $stats['entries'] = $table->count();
                $stats['expired'] = (clone $table)->where('expiration', '<=', time())->count();
                $stats['bytes'] = (int) (clone $table)->sum(DB::raw('length(value)'));
            } elseif ($driver === 'file') {
                $directory = (string) config('cache.stores.'.config('cache.default').'.path');
                $files = is_dir($directory) ? File::allFiles($directory) : [];
                $stats['entries'] = count($files);
                $stats['bytes'] = array_sum(array_map(fn ($file) => $file->getSize(), $files));
            }
        } catch (Throwable) {
            // Статистика — не главное: нет таблицы или папки — просто не покажем.
        }

        return $stats;
    }

    /**
     * Удаляет просроченные записи. В базе они копятся: Laravel удаляет запись,
     * только когда её снова спросят.
     */
    public static function prune(): int
    {
        if (self::driver() !== 'database') {
            return 0;
        }

        return self::table()->where('expiration', '<=', time())->delete();
    }

    /**
     * Записи кеша, ключ которых начинается с префикса, — только для базы.
     */
    public static function countByPrefix(string $prefix): ?int
    {
        if (self::driver() !== 'database') {
            return null;
        }

        try {
            $full = (string) config('cache.prefix').$prefix;

            return self::table()->where('key', 'like', str_replace(['%', '_'], ['\%', '\_'], $full).'%')
                ->where('expiration', '>', time())
                ->count();
        } catch (Throwable) {
            return null;
        }
    }

    protected static function driver(): string
    {
        return (string) config('cache.stores.'.config('cache.default').'.driver');
    }

    /**
     * @return Builder
     */
    protected static function table()
    {
        $store = 'cache.stores.'.config('cache.default');

        return DB::connection(config($store.'.connection'))->table((string) config($store.'.table', 'cache'));
    }
}
