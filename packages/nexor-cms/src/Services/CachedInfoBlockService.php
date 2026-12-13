<?php

namespace Nexor\Cms\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Nexor\Cms\Models\Iblock;
use Nexor\Cms\Models\IblockElement;
use Nexor\Cms\Models\IblockSection;
use Nexor\Cms\Support\Performance\ComponentCache;

/**
 * `InfoBlockService` с кешем выборок — его отдаёт контейнер.
 *
 * Кешируются чтения, на которых стоят компоненты. Внутренние вызовы сервиса
 * (раздел → `getElements`) идут через эти же методы, поэтому кеш достаётся и
 * им. Пока кеш компонентов выключен в «Кешировании», всё работает как раньше.
 */
class CachedInfoBlockService extends InfoBlockService
{
    public function getInfoBlockByCode(string|int $code): ?Iblock
    {
        $key = trim((string) $code);

        if (array_key_exists($key, $this->blocks)) {
            return $this->blocks[$key];
        }

        return $this->blocks[$key] = ComponentCache::remember(__FUNCTION__, [$key], fn () => parent::getInfoBlockByCode($code));
    }

    public function getElements(
        string $code,
        array $filter = [],
        array $order = ['sort' => 'asc'],
        ?int $perPage = null,
        ?int $page = null,
        ?int $limit = null,
    ): Collection|LengthAwarePaginator {
        return ComponentCache::remember(
            __FUNCTION__,
            func_get_args(),
            fn () => parent::getElements($code, $filter, $order, $perPage, $page, $limit),
            paginated: $perPage !== null && $page === null,
        );
    }

    public function getElementById(string $code, int $id): ?IblockElement
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getElementById($code, $id));
    }

    public function getElementByCode(string $infoBlockCode, string $elementCode): ?IblockElement
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getElementByCode($infoBlockCode, $elementCode));
    }

    public function getFirstElement(string $code, array $filter = [], array $order = ['sort' => 'asc']): ?IblockElement
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getFirstElement($code, $filter, $order));
    }

    public function getLatestElements(string $code, int $count = 10, array $filter = []): Collection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getLatestElements($code, $count, $filter));
    }

    public function getPopularElements(string $code, string $metric = 'views', int $count = 10, array $filter = []): Collection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getPopularElements($code, $metric, $count, $filter));
    }

    public function countElements(string $code, array $filter = []): int
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::countElements($code, $filter));
    }

    public function getSections(string $code, bool $activeOnly = true): Collection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getSections($code, $activeOnly));
    }

    public function getSectionById(string $code, int $sectionId): ?IblockSection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getSectionById($code, $sectionId));
    }

    public function getSectionByPath(string $infoBlockCode, string $path): ?IblockSection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getSectionByPath($infoBlockCode, $path));
    }

    public function getSectionByCode(string $infoBlockCode, string $sectionCode): ?IblockSection
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getSectionByCode($infoBlockCode, $sectionCode));
    }

    public function getPriceRange(string $code, array $filter = []): ?array
    {
        return ComponentCache::remember(__FUNCTION__, func_get_args(), fn () => parent::getPriceRange($code, $filter));
    }
}
