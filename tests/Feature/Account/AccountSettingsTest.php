<?php

namespace Tests\Feature\Account;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Nexor\Account\Support\Account;
use Nexor\Cms\Models\Agreement;
use Nexor\Cms\Models\Role;
use Nexor\Cms\Support\Secrets;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Настройки кабинета в панели.
 */
class AccountSettingsTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    public function test_the_settings_need_their_permission(): void
    {
        $this->actingAs($this->adminWith())->getJson('/admin/api/account/settings')->assertForbidden();

        $this->actingAs($this->adminWith(['account.settings.view']))
            ->getJson('/admin/api/account/settings')
            ->assertOk()
            ->assertJsonPath('settings.path', 'personal')
            ->assertJsonFragment(['code' => 'email', 'show' => true, 'required' => true, 'login' => true]);
    }

    public function test_settings_are_saved_and_the_roles_appear(): void
    {
        $agreement = Agreement::factory()->create();

        $this->actingAs($this->adminWith(['account.settings.update']))->putJson('/admin/api/account/settings', $this->payload([
            'path' => 'lk',
            'email_verification' => true,
            'agreement' => true,
            'agreement_id' => $agreement->id,
            'fields' => [
                'phone' => ['show' => true, 'required' => true, 'login' => true],
                'login' => ['show' => false, 'required' => false, 'login' => true],
            ],
        ]))->assertOk()->assertJsonPath('settings.path', 'lk');

        $this->assertSame('lk', Account::path());
        $this->assertTrue(Account::verifiesEmail());
        $this->assertSame(['email', 'phone', 'login'], Account::loginFields());
        $this->assertSame('E-mail, телефон или логин', Account::loginLabel());

        $this->assertTrue(Role::query()->where('code', 'user')->where('is_system', true)->exists());
        $this->assertTrue(Role::query()->where('code', 'wholesale')->exists());
    }

    public function test_the_path_cannot_take_the_panel_address(): void
    {
        $this->actingAs($this->adminWith(['account.settings.update']))
            ->putJson('/admin/api/account/settings', $this->payload(['path' => 'admin']))
            ->assertJsonValidationErrors('path');
    }

    public function test_a_captcha_secret_is_kept_encrypted_and_masked(): void
    {
        $admin = $this->adminWith(['account.settings.view', 'account.settings.update']);

        $this->actingAs($admin)->putJson('/admin/api/account/settings', $this->payload([
            'protection' => ['captcha' => 'google', 'google' => ['site_key' => 'site', 'secret_key' => 'top-secret', 'version' => 'v2']],
        ]))->assertOk()->assertJsonPath('settings.protection.google.secret_key', Secrets::MASK);

        $this->assertNotSame('top-secret', Account::settings()['protection']['google']['secret_key']);

        // Маска обратно — «не менять».
        $this->actingAs($admin)->putJson('/admin/api/account/settings', $this->payload([
            'protection' => ['captcha' => 'google', 'google' => ['site_key' => 'site', 'secret_key' => Secrets::MASK, 'version' => 'v2']],
        ]))->assertOk();

        $this->assertSame('top-secret', Secrets::decrypt(Account::settings()['protection']['google']['secret_key']));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'path' => 'personal',
            'registration' => true,
            'email_verification' => false,
            'agreement' => false,
            'agreement_id' => null,
            'guest_accounts' => true,
            'sections' => ['orders' => true],
            'fields' => [
                'name' => ['show' => true, 'required' => true, 'login' => false],
                'email' => ['show' => true, 'required' => true, 'login' => true],
            ],
            'protection' => ['captcha' => 'none'],
        ], $overrides);
    }
}
