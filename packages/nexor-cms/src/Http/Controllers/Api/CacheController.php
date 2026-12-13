<?php

namespace Nexor\Cms\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Nexor\Cms\Models\Setting;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\MenuResolver;
use Nexor\Cms\Support\Performance\ComponentCache;
use Nexor\Cms\Support\Performance\DataCaches;
use Nexor\Cms\Support\Performance\Health;
use Nexor\Cms\Support\Performance\LaravelCache;
use RuntimeException;

/**
 * «Кеширование»: состояние сервера, кеш Laravel, кеш данных CMS и компонентов.
 */
class CacheController extends ApiController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->state()]);
    }

    /**
     * Собрать или сбросить кеш Laravel — то же, что `php artisan optimize`.
     */
    public function laravel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['build', 'clear'])],
            'part' => ['nullable', Rule::in(['all', ...array_keys(LaravelCache::PARTS)])],
        ]);

        try {
            $output = LaravelCache::run($validated['action'], $validated['part'] ?? 'all');
        } catch (RuntimeException $exception) {
            return $this->refuse($exception->getMessage());
        }

        ActivityLogger::log('updated', null, ($validated['action'] === 'build' ? 'Собран' : 'Сброшен').' кеш Laravel: '.($validated['part'] ?? 'all'));

        return $this->ok($validated['action'] === 'build' ? 'Кеш собран.' : 'Кеш сброшен.', [
            'output' => $output,
            'data' => $this->state(),
        ]);
    }

    /**
     * Сбросить кеш данных: один (`code`) или весь кеш приложения (`all`).
     */
    public function clear(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', Rule::in(['all', ...array_keys(DataCaches::all())])],
        ]);

        if ($validated['code'] === 'all') {
            DataCaches::flushAll();
        } else {
            DataCaches::clear($validated['code']);
        }

        ActivityLogger::log('updated', null, 'Сброшен кеш: '.$validated['code']);

        return $this->ok('Кеш сброшен.', ['data' => $this->state()]);
    }

    /**
     * Удалить просроченные записи кеша в базе.
     */
    public function prune(): JsonResponse
    {
        $deleted = DataCaches::prune();

        return $this->ok('Удалено просроченных записей: '.$deleted.'.', ['data' => $this->state()]);
    }

    public function settings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'components' => ['required', 'boolean'],
            'components_ttl' => ['required', 'integer', 'min:60', 'max:604800'],
            'menu' => ['required', 'boolean'],
            'menu_ttl' => ['required', 'integer', 'min:60', 'max:604800'],
        ], [], [
            'components_ttl' => 'время жизни кеша компонентов',
            'menu_ttl' => 'время жизни кеша меню',
        ]);

        foreach ($validated as $key => $value) {
            Setting::put('cache.'.$key, is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        }

        // Время жизни или выключатель поменялись — прежние записи не нужны.
        ComponentCache::flush();
        MenuResolver::forget();

        ActivityLogger::log('updated', null, 'Настройки кеширования');

        return $this->ok('Настройки кеширования сохранены.', ['data' => $this->state()]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function state(): array
    {
        return [
            'checks' => Health::checks(),
            'laravel' => LaravelCache::status(),
            'laravel_problem' => LaravelCache::problem(),
            'store' => DataCaches::stats(),
            'caches' => collect(DataCaches::all())
                ->map(fn (array $cache, string $code): array => ['code' => $code, 'label' => $cache['label'], 'hint' => $cache['hint']])
                ->values(),
            'components_entries' => ComponentCache::stats()['entries'],
            'settings' => [
                'components' => (bool) Setting::get('cache.components', false),
                'components_ttl' => (int) Setting::get('cache.components_ttl', 3600),
                'menu' => MenuResolver::cacheEnabled(),
                'menu_ttl' => MenuResolver::ttl(),
            ],
        ];
    }
}
