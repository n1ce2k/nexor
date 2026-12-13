<?php

namespace Nexor\Cms\Support\Performance;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Кеш самого Laravel: конфигурация, маршруты, шаблоны, события.
 *
 * То, что делает `php artisan optimize`. Собранный кеш конфигурации отключает
 * чтение `.env`, поэтому CMS пересобирает его сама после своих правок `.env`,
 * обновления и восстановления (`refresh()`), — иначе правка бы «не доходила».
 */
class LaravelCache
{
    /**
     * Части кеша: код => [название, команда сборки, команда сброса].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const PARTS = [
        'config' => ['Конфигурация', 'config:cache', 'config:clear'],
        'routes' => ['Маршруты', 'route:cache', 'route:clear'],
        'views' => ['Шаблоны', 'view:cache', 'view:clear'],
        'events' => ['События', 'event:cache', 'event:clear'],
    ];

    /**
     * @return array<string, array{label: string, cached: bool, built_at: string|null, stale: bool}>
     */
    public static function status(): array
    {
        $env = app()->environmentFilePath();
        $envChanged = is_file($env) ? (int) filemtime($env) : 0;
        $status = [];

        foreach (self::PARTS as $part => [$label]) {
            $path = self::path($part);
            $cached = $path !== null && ($part === 'views' ? self::viewsCompiled() : is_file($path));
            $builtAt = $cached && $part !== 'views' ? (int) filemtime($path) : null;

            $status[$part] = [
                'label' => $label,
                'cached' => $cached,
                'built_at' => $builtAt ? date('c', $builtAt) : null,
                // .env правили после сборки — сайт его не видит.
                'stale' => $part === 'config' && $builtAt !== null && $envChanged > $builtAt,
            ];
        }

        return $status;
    }

    public static function isOptimized(): bool
    {
        return app()->configurationIsCached();
    }

    /**
     * Собрать (`build`) или сбросить (`clear`) часть кеша или всё (`all`).
     *
     * @return string Вывод команды — для журнала и сообщения в панели.
     */
    public static function run(string $action, string $part = 'all'): string
    {
        if (! in_array($action, ['build', 'clear'], true) || ($part !== 'all' && ! isset(self::PARTS[$part]))) {
            throw new RuntimeException('Неизвестное действие с кешем.');
        }

        self::ensureWritable();

        $commands = $part === 'all'
            ? array_column(self::PARTS, $action === 'build' ? 1 : 2)
            : [self::PARTS[$part][$action === 'build' ? 1 : 2]];

        $output = '';

        foreach ($commands as $command) {
            try {
                Artisan::call($command);
                $output .= trim(Artisan::output()).PHP_EOL;
            } catch (Throwable $exception) {
                // Маршрут-замыкание в routes/web.php не даёт собрать кеш маршрутов,
                // но остальное собрать можно — и сказать, что мешает.
                $output .= $command.': '.$exception->getMessage().PHP_EOL;
            }
        }

        return trim($output);
    }

    /**
     * После правки `.env`, обновления или восстановления: если кеш был собран,
     * собрать заново, иначе ничего не делать.
     */
    public static function refresh(?bool $wasOptimized = null): void
    {
        if (! ($wasOptimized ?? self::isOptimized())) {
            return;
        }

        try {
            self::run('build');
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Почему кеш не собрать: папки закрыты на запись. null — всё в порядке.
     */
    public static function problem(): ?string
    {
        foreach ([app()->bootstrapPath('cache'), (string) config('view.compiled')] as $directory) {
            if ($directory !== '' && is_dir($directory) && ! is_writable($directory)) {
                return 'PHP сайта не может писать в '.$directory.' — кеш Laravel не собрать и не сбросить. '
                    .'Отдайте папку пользователю, от которого работает сайт.';
            }
        }

        return null;
    }

    protected static function ensureWritable(): void
    {
        if ($problem = self::problem()) {
            throw new RuntimeException($problem);
        }
    }

    protected static function path(string $part): ?string
    {
        return match ($part) {
            'config' => app()->getCachedConfigPath(),
            'routes' => app()->getCachedRoutesPath(),
            'events' => app()->getCachedEventsPath(),
            'views' => (string) config('view.compiled'),
            default => null,
        };
    }

    /**
     * Шаблоны компилируются и без `view:cache` — по мере открытия страниц.
     * «Собран» здесь значит, что скомпилированные файлы есть.
     */
    protected static function viewsCompiled(): bool
    {
        $directory = (string) config('view.compiled');

        return $directory !== '' && is_dir($directory) && File::glob($directory.'/*.php') !== [];
    }
}
