<?php

namespace Nexor\Account\Support;

use Closure;

/**
 * Разделы меню кабинета — точка расширения.
 *
 * Модуль или сайт добавляет свой раздел в `boot()` провайдера:
 *
 *     AccountSections::register('favorites', 'Избранное', fn () => route('favorites'), sort: 300);
 *
 * Раздел со своим условием (`visible`) прячется сам, когда условие ложно.
 */
class AccountSections
{
    /** @var array<string, array{label: string, url: Closure(): string, sort: int, visible: (Closure(): bool)|null, active: string|null}> */
    protected static array $sections = [];

    /**
     * @param  Closure(): string  $url
     * @param  (Closure(): bool)|null  $visible
     * @param  string|null  $active  Имя маршрута (можно с «*»), на котором пункт подсвечен.
     */
    public static function register(string $code, string $label, Closure $url, int $sort = 500, ?Closure $visible = null, ?string $active = null): void
    {
        self::$sections[$code] = compact('label', 'url', 'sort', 'visible', 'active');
    }

    /**
     * Видимые разделы по порядку.
     *
     * @return array<int, array{code: string, label: string, url: string, active: bool}>
     */
    public static function all(): array
    {
        $sections = [];

        foreach (self::$sections as $code => $section) {
            if ($section['visible'] !== null && ! ($section['visible'])()) {
                continue;
            }

            $sections[] = [
                'code' => $code,
                'label' => $section['label'],
                'url' => ($section['url'])(),
                'active' => $section['active'] !== null && request()->routeIs($section['active']),
                'sort' => $section['sort'],
            ];
        }

        usort($sections, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return $sections;
    }

    /**
     * Для тестов: разделы регистрирует провайдер заново.
     */
    public static function flush(): void
    {
        self::$sections = [];
    }
}
