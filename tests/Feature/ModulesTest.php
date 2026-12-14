<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Nexor\Cms\Support\Modules\Module;
use Nexor\Cms\Support\Nexor;
use Nexor\Cms\Support\Permissions;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Модули и их функции. Редакция у CMS одна — функции зависят только от того,
 * включён ли модуль.
 */
class ModulesTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    protected function registerModule(): Module
    {
        $module = new class extends Module
        {
            public function code(): string
            {
                return 'demo';
            }

            public function name(): string
            {
                return 'Демо';
            }

            public function features(): array
            {
                return [
                    'demo.basic' => ['label' => 'Базовое'],
                    'demo.extra' => ['label' => 'Расширенное'],
                ];
            }

            public function permissions(): array
            {
                return ['demo' => ['label' => 'Демо', 'sort' => 900, 'items' => ['demo.view' => 'Смотреть демо']]];
            }

            public function defaultSettings(): array
            {
                return ['mode' => 'page', 'rates' => ['USD' => 90]];
            }
        };

        Nexor::modules()->register($module);

        return $module;
    }

    // ---------------------------------------------------------------- лицензия

    // ----------------------------------------------------------------- функции

    public function test_every_feature_is_available_without_a_key(): void
    {
        $this->registerModule();

        config(['nexor.license_key' => null]);

        $this->assertTrue(Nexor::feature('demo'));
        $this->assertTrue(Nexor::feature('demo.basic'));
        $this->assertTrue(Nexor::feature('demo.extra'));
        $this->assertTrue(Nexor::feature('catalog.offers'));
    }

    public function test_an_unknown_feature_is_never_available(): void
    {
        $this->assertFalse(Nexor::feature('nothing.here'));
    }

    public function test_a_switched_off_module_hides_its_features(): void
    {
        $this->registerModule();

        Nexor::modules()->setEnabled('demo', false);

        $this->assertFalse(Nexor::feature('demo'));
        $this->assertFalse(Nexor::feature('demo.basic'));
    }

    public function test_the_feature_directive_hides_template_parts(): void
    {
        $this->registerModule();

        $this->assertStringContainsString('есть', Blade::render("@feature('demo.basic') есть @else нет @endfeature"));

        Nexor::modules()->setEnabled('demo', false);

        $this->assertStringContainsString('нет', Blade::render("@feature('demo.basic') есть @else нет @endfeature"));
    }

    // --------------------------------------------------------------- настройки

    public function test_module_settings_lie_over_the_defaults(): void
    {
        $this->registerModule();

        Nexor::modules()->updateSettings('demo', ['mode' => 'offcanvas']);

        $settings = Nexor::modules()->settings('demo');

        $this->assertSame('offcanvas', $settings['mode']);
        $this->assertSame(['USD' => 90], $settings['rates']);
    }

    // ----------------------------------------------------------------- панель

    public function test_the_modules_page_describes_the_modules(): void
    {
        $this->registerModule();

        $response = $this->actingAs($this->adminWith(['modules.view']))
            ->getJson('/admin/api/modules')
            ->assertOk()
            ->assertJsonMissingPath('license');

        $demo = collect($response->json('modules'))->firstWhere('code', 'demo');

        $this->assertTrue($demo['is_active']);
        $this->assertArrayNotHasKey('is_licensed', $demo);
        $this->assertContains('catalog.offers', array_column($response->json('features'), 'code'));
    }

    public function test_a_module_can_be_switched_off_from_the_panel(): void
    {
        $this->registerModule();

        $this->actingAs($this->adminWith(['modules.update']))
            ->putJson('/admin/api/modules/demo', ['is_enabled' => false])
            ->assertOk()
            ->assertJsonPath('module.is_active', false);

        $this->assertFalse(Nexor::modules()->enabled('demo'));
    }

    public function test_switching_modules_needs_the_permission(): void
    {
        $this->registerModule();

        $this->actingAs($this->adminWith(['modules.view']))
            ->putJson('/admin/api/modules/demo', ['is_enabled' => false])
            ->assertForbidden();
    }

    public function test_the_bootstrap_tells_the_panel_what_is_available(): void
    {
        $this->registerModule();
        Nexor::modules()->setEnabled('demo', false);

        $features = $this->actingAs($this->superAdmin())
            ->getJson('/admin/api/bootstrap')
            ->assertOk()
            ->json('features');

        // В кодах функций есть точка, поэтому не через assertJsonPath.
        $this->assertTrue($features['catalog.offers']);
        $this->assertFalse($features['demo.basic']);
    }

    public function test_module_permissions_join_the_catalogue(): void
    {
        $this->registerModule();

        $this->assertArrayHasKey('demo', Permissions::definitions());
    }

    // ---------------------------------------------------- торговые предложения

}
