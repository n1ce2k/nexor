<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Nexor\Cms\Models\Iblock;
use Nexor\Cms\Models\IblockElement;
use Nexor\Cms\Models\Setting;
use Nexor\Cms\Services\InfoBlockService;
use Nexor\Cms\Support\MenuResolver;
use Nexor\Cms\Support\Performance\ComponentCache;
use Nexor\Cms\Support\Performance\LaravelCache;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * «Кеширование»: кеш выборок компонентов, кеш Laravel и экран в панели.
 */
class CachingTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    /** @var array<string, string> */
    protected array $cachePaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Как на сайте: кеш сериализует значения, а объекты по умолчанию не
        // восстанавливает (Laravel 13, cache.serializable_classes = false).
        config([
            'cache.stores.serialized' => ['driver' => 'array', 'serialize' => true],
            'cache.default' => 'serialized',
            'cache.serializable_classes' => false,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->cachePaths as $name => $path) {
            @unlink($path);
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------- кеш компонентов

    public function test_a_cached_listing_does_not_query_the_elements_again(): void
    {
        $this->enableComponentCache();
        $this->news(3);

        $first = $this->render('<x-nexor::catalog.section iblock="news" />');
        $queries = $this->elementQueries(fn () => $this->render('<x-nexor::catalog.section iblock="news" />'));

        $this->assertSame($first, $this->render('<x-nexor::catalog.section iblock="news" />'));
        $this->assertSame(0, $queries);
    }

    public function test_an_edit_in_the_panel_shows_up_at_once(): void
    {
        $this->enableComponentCache();
        [$element] = $this->news(1, 'Старое название');

        $this->assertStringContainsString('Старое название', $this->render('<x-nexor::catalog.section iblock="news" />'));

        $element->update(['name' => 'Новое название']);

        $html = $this->render('<x-nexor::catalog.section iblock="news" />');
        $this->assertStringContainsString('Новое название', $html);
        $this->assertStringNotContainsString('Старое название', $html);
    }

    public function test_a_bulk_update_bypassing_models_flushes_too(): void
    {
        $this->enableComponentCache();
        $this->news(1, 'До импорта');
        $this->render('<x-nexor::catalog.section iblock="news" />');

        DB::table('iblock_elements')->update(['name' => 'После импорта']);

        $this->assertStringContainsString('После импорта', $this->render('<x-nexor::catalog.section iblock="news" />'));
    }

    public function test_the_view_counter_does_not_flush_the_cache(): void
    {
        $this->enableComponentCache();
        [$element] = $this->news(1);
        $this->render('<x-nexor::catalog.section iblock="news" />');

        $element->increment('views');

        $this->assertSame(0, $this->elementQueries(fn () => $this->render('<x-nexor::catalog.section iblock="news" />')));
    }

    public function test_a_component_can_opt_out_and_the_attribute_stays_off_the_page(): void
    {
        $this->enableComponentCache();
        $this->news(2);
        $this->render('<x-nexor::catalog.section iblock="news" cache="0" />');

        $queries = $this->elementQueries(function () use (&$html): void {
            $html = $this->render('<x-nexor::catalog.section iblock="news" cache="0" />');
        });

        $this->assertGreaterThan(0, $queries);
        $this->assertStringNotContainsString('cache="0"', $html);
    }

    public function test_pagination_links_follow_the_page_that_shows_them(): void
    {
        $this->enableComponentCache();
        $this->news(3);

        $html = $this->withRequest('/other-page', fn () => $this->render('<x-nexor::catalog.section iblock="news" :per-page="2" />'));
        $first = $this->withRequest('/first-page', fn () => $this->render('<x-nexor::catalog.section iblock="news" :per-page="2" />'));

        $this->assertStringContainsString('/first-page?page=2', $first);
        $this->assertStringContainsString('/other-page?page=2', $html);
    }

    public function test_switched_off_cache_changes_nothing(): void
    {
        $this->news(2);
        $this->render('<x-nexor::catalog.section iblock="news" />');

        $this->assertGreaterThan(0, $this->elementQueries(fn () => $this->render('<x-nexor::catalog.section iblock="news" />')));
    }

    public function test_only_writes_to_content_tables_are_noticed(): void
    {
        $this->assertSame('iblock_elements', ComponentCache::writtenTable('update `iblock_elements` set `name` = ? where `id` = ?'));
        $this->assertSame('catalog_products', ComponentCache::writtenTable('insert into "catalog_products" ("price") values (?)'));
        $this->assertSame('iblock_sections', ComponentCache::writtenTable('DELETE FROM iblock_sections WHERE id = 1'));
        $this->assertNull(ComponentCache::writtenTable('select * from `iblock_elements`'));
        $this->assertNull(ComponentCache::writtenTable('update `iblock_elements` set `views` = `views` + 1 where `id` = ?'));
    }

    // ------------------------------------------------------------ экран

    public function test_the_screen_needs_its_own_permission(): void
    {
        $this->actingAs($this->adminWith(['settings.update']))
            ->getJson(route('admin.api.cache.index'))
            ->assertForbidden();

        $this->actingAs($this->adminWith(['cache.manage']))
            ->getJson(route('admin.api.cache.index'))
            ->assertOk()
            ->assertJsonPath('data.settings.components', false)
            ->assertJsonFragment(['code' => 'opcache'])
            ->assertJsonFragment(['code' => 'components']);
    }

    public function test_settings_switch_the_component_and_menu_caches(): void
    {
        $this->actingAs($this->adminWith(['cache.manage']))->putJson(route('admin.api.cache.settings'), [
            'components' => true,
            'components_ttl' => 600,
            'menu' => false,
            'menu_ttl' => 120,
        ])->assertOk()->assertJsonPath('data.settings.components', true);

        $this->assertTrue(ComponentCache::enabled());
        $this->assertSame(600, ComponentCache::ttl());
        $this->assertFalse(MenuResolver::cacheEnabled());
        $this->assertSame(120, MenuResolver::ttl());
    }

    public function test_a_data_cache_is_cleared_from_the_panel(): void
    {
        $this->enableComponentCache();
        $this->news(1);
        $this->render('<x-nexor::catalog.section iblock="news" />');

        $this->actingAs($this->adminWith(['cache.manage']))
            ->postJson(route('admin.api.cache.clear'), ['code' => 'components'])
            ->assertOk();

        $this->assertGreaterThan(0, $this->elementQueries(fn () => $this->render('<x-nexor::catalog.section iblock="news" />')));

        $this->actingAs($this->adminWith(['cache.manage']))
            ->postJson(route('admin.api.cache.clear'), ['code' => 'nothing'])
            ->assertJsonValidationErrors('code');
    }

    public function test_the_laravel_cache_is_built_and_cleared(): void
    {
        // Кеш событий собирается в этом же процессе; конфигурацию и маршруты
        // Laravel собирает в свежем приложении, а у теста база в памяти — пустая.
        $this->sandboxLaravelCache();

        $this->actingAs($this->adminWith(['cache.manage']))
            ->postJson(route('admin.api.cache.laravel'), ['action' => 'build', 'part' => 'events'])
            ->assertOk()
            ->assertJsonPath('data.laravel.events.cached', true);

        $this->assertFileExists($this->cachePaths['APP_EVENTS_CACHE']);

        $this->actingAs($this->adminWith(['cache.manage']))
            ->postJson(route('admin.api.cache.laravel'), ['action' => 'clear', 'part' => 'events'])
            ->assertOk()
            ->assertJsonPath('data.laravel.events.cached', false);

        $this->assertFileDoesNotExist($this->cachePaths['APP_EVENTS_CACHE']);
    }

    public function test_an_env_edited_after_the_build_is_reported(): void
    {
        $this->sandboxLaravelCache();
        file_put_contents($this->cachePaths['APP_CONFIG_CACHE'], '<?php return [];');
        touch($this->cachePaths['APP_CONFIG_CACHE'], time() - 3600);

        $status = LaravelCache::status()['config'];

        $this->assertTrue($status['cached']);
        $this->assertSame(is_file(app()->environmentFilePath()) && filemtime(app()->environmentFilePath()) > time() - 3600, $status['stale']);
    }

    // --------------------------------------------------------------- помощь

    protected function enableComponentCache(): void
    {
        Setting::put('cache.components', '1');
        Setting::put('cache.components_ttl', '3600');
        ComponentCache::flush();
    }

    /**
     * @return array<int, IblockElement>
     */
    protected function news(int $count, ?string $name = null): array
    {
        $iblock = Iblock::factory()->create(['code' => 'news', 'is_active' => true, 'has_sections' => false]);

        return IblockElement::factory()->count($count)->for($iblock)->create(
            $name ? ['name' => $name, 'is_active' => true] : ['is_active' => true],
        )->all();
    }

    protected function render(string $blade): string
    {
        // Новый сервис на каждый показ — как новый запрос: память процесса не в счёт.
        $this->app->forgetInstance(InfoBlockService::class);

        return Blade::render($blade);
    }

    protected function elementQueries(\Closure $callback): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count): void {
            if (preg_match('/from\s+[`"]?iblock_elements/i', $query->sql)) {
                $count++;
            }
        });

        $callback();

        return $count;
    }

    protected function withRequest(string $uri, \Closure $callback): mixed
    {
        $request = Request::create($uri);
        $this->app->instance('request', $request);
        Paginator::currentPathResolver(fn () => $request->url());

        return $callback();
    }

    /**
     * Кеш Laravel — во временные файлы, а не в bootstrap/cache проекта.
     */
    protected function sandboxLaravelCache(): void
    {
        $directory = storage_path('framework/testing');
        File::ensureDirectoryExists($directory);

        // Путь относительный: абсолютным Laravel считает только путь от «/»,
        // а на Windows он начинается с буквы диска.
        foreach (['APP_CONFIG_CACHE' => 'config', 'APP_ROUTES_CACHE' => 'routes', 'APP_EVENTS_CACHE' => 'events'] as $name => $file) {
            $relative = 'storage/framework/testing/cache-test-'.$file.'.php';
            @unlink(base_path($relative));

            $this->cachePaths[$name] = base_path($relative);
            $_ENV[$name] = $_SERVER[$name] = $relative;
            putenv($name.'='.$relative);
        }
    }
}
