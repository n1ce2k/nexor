<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Свой профиль: правит его любой, кто входит в панель, без права на пользователей.
 */
class ProfileTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    public function test_anyone_in_the_panel_sees_their_own_profile(): void
    {
        $user = $this->adminWith();

        $this->actingAs($user)
            ->getJson(route('admin.api.profile.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_the_profile_is_saved_without_the_users_permission(): void
    {
        $user = $this->adminWith();

        $this->actingAs($user)->putJson(route('admin.api.profile.update'), [
            'name' => 'Новое Имя',
            'login' => 'new-login',
            'email' => 'new@example.test',
            'phone' => '+7 900 000-00-00',
        ])->assertOk()->assertJsonPath('data.name', 'Новое Имя');

        $user->refresh();

        $this->assertSame('new-login', $user->login);
        $this->assertSame('new@example.test', $user->email);
    }

    public function test_someone_elses_email_cannot_be_taken(): void
    {
        $user = $this->adminWith();
        $other = User::factory()->create();

        $this->actingAs($user)->putJson(route('admin.api.profile.update'), [
            'name' => $user->name,
            'login' => $user->login,
            'email' => $other->email,
        ])->assertJsonValidationErrors('email');
    }

    public function test_the_password_changes_only_with_the_current_one(): void
    {
        $user = $this->adminWith();

        $this->actingAs($user)->putJson(route('admin.api.profile.password'), [
            'current_password' => 'wrong-password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertJsonValidationErrors('current_password');

        $this->actingAs($user)->putJson(route('admin.api.profile.password'), [
            'current_password' => 'password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));
    }

    public function test_a_guest_has_no_profile(): void
    {
        $this->getJson(route('admin.api.profile.show'))->assertUnauthorized();
    }
}
