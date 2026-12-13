<?php

namespace Nexor\Cms\Support\Performance;

use Nexor\Cms\Support\Updates\ComposerRunner;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Что на этом сервере мешает скорости — с подсказкой, что сделать.
 *
 * Только смотрит, ничего не меняет. OPcache проверяется здесь, в веб-запросе:
 * у консольного PHP свои настройки, и `php -i` в терминале скажет не то.
 */
class Health
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const PROBLEM = 'problem';

    /**
     * @return array<int, array{code: string, label: string, status: string, value: string, hint: string|null}>
     */
    public static function checks(): array
    {
        return [
            self::debug(),
            self::opcache(),
            self::optimized(),
            self::cacheStore(),
            self::sessions(),
            self::components(),
            self::php(),
        ];
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function debug(): array
    {
        $debug = (bool) config('app.debug');
        $production = app()->isProduction();

        return self::check(
            'debug',
            'Режим отладки',
            $debug ? ($production ? self::PROBLEM : self::WARNING) : self::OK,
            ($debug ? 'включён' : 'выключен').', APP_ENV='.app()->environment(),
            $debug ? 'На рабочем сайте: APP_DEBUG=false в .env. Отладка замедляет сайт и показывает посетителям ошибки с путями к файлам.' : null,
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function opcache(): array
    {
        $enabled = function_exists('opcache_get_status') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);

        $value = 'выключен';

        if ($enabled) {
            $value = 'включён';

            try {
                $status = @opcache_get_status(false);

                if (is_array($status) && isset($status['memory_usage']['used_memory'])) {
                    $used = $status['memory_usage']['used_memory'];
                    $total = $used + $status['memory_usage']['free_memory'];
                    $value .= ', память '.round($used / 1048576).' из '.round($total / 1048576).' МБ';
                }
            } catch (Throwable) {
                // opcache.restrict_api — подробностей не дают, но включён.
            }
        }

        return self::check(
            'opcache',
            'OPcache',
            $enabled ? self::OK : self::PROBLEM,
            $value,
            $enabled ? null : 'Самое большое ускорение PHP: без него каждый запрос заново разбирает тысячи файлов. Включите opcache.enable=1 в настройках PHP сайта (на хостинге — в панели, раздел PHP).',
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function optimized(): array
    {
        $status = LaravelCache::status();
        $config = $status['config'];

        return self::check(
            'optimize',
            'Кеш Laravel',
            match (true) {
                $config['stale'] => self::PROBLEM,
                $config['cached'] && $status['routes']['cached'] => self::OK,
                default => self::WARNING,
            },
            match (true) {
                $config['stale'] => '.env менялся после сборки',
                $config['cached'] => 'собран',
                default => 'не собран',
            },
            match (true) {
                $config['stale'] => 'Пока кеш собран, сайт не читает .env: правки в нём не действуют. Нажмите «Собрать кеш» ниже.',
                ! $config['cached'] => 'На рабочем сайте нажмите «Собрать кеш» ниже — это php artisan optimize.',
                default => null,
            },
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function cacheStore(): array
    {
        $driver = (string) config('cache.stores.'.config('cache.default').'.driver', config('cache.default'));

        return self::check(
            'cache_store',
            'Где хранится кеш',
            in_array($driver, ['database', 'array', 'null'], true) ? self::WARNING : self::OK,
            $driver.' (CACHE_STORE)',
            match ($driver) {
                'database' => 'Каждое чтение кеша — запрос к базе. Быстрее: CACHE_STORE=file в .env, а если на сервере есть Redis — CACHE_STORE=redis.',
                'array', 'null' => 'Кеш не сохраняется между запросами — он фактически выключен. Укажите CACHE_STORE=file в .env.',
                default => null,
            },
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function sessions(): array
    {
        $driver = (string) config('session.driver');

        return self::check(
            'sessions',
            'Где хранятся сессии',
            $driver === 'database' ? self::WARNING : self::OK,
            $driver.' (SESSION_DRIVER)',
            $driver === 'database' ? 'Сессия читается и пишется на каждый запрос. Быстрее: SESSION_DRIVER=file или redis. При смене все посетители выйдут из аккаунтов.' : null,
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function components(): array
    {
        $enabled = ComponentCache::enabled();

        return self::check(
            'components',
            'Кеш компонентов',
            $enabled ? self::OK : self::WARNING,
            $enabled ? 'включён, '.ComponentCache::ttl().' сек.' : 'выключен',
            $enabled ? null : 'Включите ниже: списки, разделы и фильтры каталога перестанут ходить в базу на каждый показ.',
        );
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function php(): array
    {
        $console = self::consolePhp();
        $differs = $console !== null && self::minor($console) !== self::minor(PHP_VERSION);

        return self::check(
            'php',
            'PHP',
            $differs ? self::WARNING : self::OK,
            'сайт '.PHP_VERSION.($console !== null ? ', консоль '.$console : ''),
            $differs ? 'Консольный PHP другой версии: composer, запущенный в консоли или из «Обновлений», подберёт пакеты не под PHP сайта, и сайт может не запуститься. Укажите NEXOR_PHP=путь к PHP сайта в .env.' : null,
        );
    }

    protected static function consolePhp(): ?string
    {
        try {
            $process = new Process([ComposerRunner::php(), '-r', 'echo PHP_VERSION;']);
            $process->setTimeout(5)->run();

            $version = trim($process->getOutput());

            return $process->isSuccessful() && preg_match('/^\d+\.\d+/', $version) ? $version : null;
        } catch (Throwable) {
            // proc_open запрещён — консольный PHP не узнать.
            return null;
        }
    }

    protected static function minor(string $version): string
    {
        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    /**
     * @return array{code: string, label: string, status: string, value: string, hint: string|null}
     */
    protected static function check(string $code, string $label, string $status, string $value, ?string $hint): array
    {
        return compact('code', 'label', 'status', 'value', 'hint');
    }
}
