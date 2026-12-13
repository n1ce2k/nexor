<?php

namespace Nexor\Cms\Console;

use Illuminate\Console\Command;
use Nexor\Cms\Support\Performance\LaravelCache;

/**
 * Пересобирает кеш Laravel, если он был собран, — последний шаг обновления.
 *
 * После `composer update` собранный кеш конфигурации описывает старые пакеты,
 * а просто сбросить его — значит оставить сайт без ускорения. Команда
 * собирает заново то, что было собрано, и ничего не делает, если кеша не было.
 */
class CacheRefreshCommand extends Command
{
    protected $signature = 'nexor:cache:refresh';

    protected $description = 'Пересобрать кеш Laravel, если он был собран';

    public function handle(): int
    {
        if (! LaravelCache::isOptimized()) {
            $this->components->info('Кеш Laravel не собран — пересобирать нечего.');

            return self::SUCCESS;
        }

        LaravelCache::refresh(true);
        $this->components->info('Кеш Laravel собран заново.');

        return self::SUCCESS;
    }
}
