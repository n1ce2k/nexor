<?php

namespace Nexor\Cms\View\Components;

use Closure;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component as BaseComponent;
use Illuminate\View\View;
use Nexor\Cms\Exceptions\IblockUnavailable;
use Nexor\Cms\Models\Iblock;
use Nexor\Cms\Models\IblockSection;
use Nexor\Cms\Services\InfoBlockService;
use Nexor\Cms\Support\Performance\ComponentCache;
use RuntimeException;

/**
 * Общий предок компонентов публичной части.
 *
 * У каждого компонента две независимые ручки: сам компонент —
 * это логика выборки, а проп `template` выбирает вёрстку. Шаблоны лежат в
 * пакете, но сайт может положить свой рядом:
 *
 *     php artisan nexor:component catalog.section
 *
 * После этого файл в `resources/views/vendor/nexor/components/...` побеждает
 * пакетный, а обновление CMS его не трогает.
 */
abstract class Component extends BaseComponent
{
    /** Папка шаблонов этого компонента, например `catalog.section`. */
    abstract protected function component(): string;

    protected function iblocks(): InfoBlockService
    {
        return app(InfoBlockService::class);
    }

    /**
     * Инфоблок компонента. Нет такого или он отключён — вместо компонента
     * выводится заглушка «Инфоблок недоступен» (см. resolveView).
     */
    protected function requireIblock(string|int $code): Iblock
    {
        return $this->iblocks()->getInfoBlockByCode($code)
            ?? throw new IblockUnavailable((string) $code);
    }

    /**
     * Отключённый в админке инфоблок не должен ронять страницу: компонент
     * выводит заглушку, а в лог уходит предупреждение. В режиме отладки
     * заглушка говорит, какой инфоблок не нашёлся.
     */
    public function resolveView()
    {
        if (! $this->cacheable()) {
            return $this->resolveTemplate();
        }

        // Выборка откладывается до вывода: атрибут `cache="…"` Blade отдаёт
        // компоненту уже после resolveView, а время жизни кеша нужно знать
        // до запросов к базе.
        return function (array $data = []) {
            $result = ComponentCache::within($this->cacheTtl(), fn () => $this->resolveTemplate());

            if ($result instanceof Closure) {
                $result = $result($data);
            }

            // Blade собрал данные компонента до выборки, а render() мог поменять
            // публичные свойства (выбранное предложение у catalog.element) —
            // в шаблон уходят свежие.
            return $result instanceof ViewContract
                ? new HtmlString($result->with(array_merge($data, $this->data()))->render())
                : $result;
        };
    }

    protected function resolveTemplate(): mixed
    {
        try {
            return parent::resolveView();
        } catch (IblockUnavailable $exception) {
            return $this->unavailable($exception);
        }
    }

    /**
     * Выбирает ли компонент данные инфоблоков — тогда у него есть атрибут
     * `cache`: `cache="0"` — без кеша, `cache="600"` — своё время жизни в секундах.
     */
    protected function cacheable(): bool
    {
        return false;
    }

    /**
     * Время жизни из атрибута `cache`; null — как в настройках «Кеширования».
     * Сам атрибут из вёрстки убирается — в HTML ему делать нечего.
     */
    protected function cacheTtl(): ?int
    {
        $value = $this->attributes?->get('cache');

        if ($this->attributes !== null) {
            unset($this->attributes['cache']);
        }

        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    protected function unavailable(IblockUnavailable $exception): View
    {
        Log::warning("Компонент {$this->component()}: {$exception->getMessage()}");

        return view('nexor::components.unavailable.default', [
            'iblock' => $exception->iblock,
            'component' => $this->component(),
            'debug' => (bool) config('app.debug'),
        ]);
    }

    /**
     * Раздел, открытый сейчас.
     *
     * Порядок источников: что передали пропом, потом адрес страницы
     * (`/katalog/mebel/stulya`), потом `?section=` — последнее осталось для страниц,
     * которые живут не по адресу инфоблока.
     */
    protected function currentSection(Iblock $block, ?string $code = null): ?IblockSection
    {
        if (! $block->has_sections) {
            return null;
        }

        if (is_string($code) && $code !== '' && $code !== 'none') {
            return $this->iblocks()->getSectionByCode($block->code, $code);
        }

        $path = $this->pathInside($block);

        if ($path !== '') {
            $section = $this->iblocks()->getSectionByPath($block->code, $path);

            if ($section) {
                return $section;
            }
        }

        $query = request()->query('section');

        return is_string($query) && $query !== '' && $query !== 'none'
            ? $this->iblocks()->getSectionByCode($block->code, $query)
            : null;
    }

    /**
     * Часть адреса после кода инфоблока.
     *
     * Последний сегмент может оказаться элементом, а не разделом, но тогда
     * поиск по пути просто ничего не найдёт, и это верный ответ.
     */
    protected function pathInside(Iblock $block): string
    {
        $path = trim(request()->path(), '/');
        $prefix = $block->code.'/';

        return str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : '';
    }

    /**
     * Вьюха выбранного шаблона.
     *
     * @param  array<string, mixed>  $data
     */
    protected function template(string $name, array $data): View
    {
        $view = 'nexor::components.'.$this->component().'.'.$name;

        if (! view()->exists($view)) {
            throw new RuntimeException(
                "Шаблон «{$name}» компонента «{$this->component()}» не найден. ".
                'Ожидался файл resources/views/vendor/nexor/components/'.
                str_replace('.', '/', $this->component())."/{$name}.blade.php."
            );
        }

        return view($view, $data);
    }
}
