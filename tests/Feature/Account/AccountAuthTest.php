<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Nexor\Account\Support\AccountLinks;
use Nexor\Cms\Mail\FormMessage;
use Nexor\Cms\Support\Nexor;
use Tests\TestCase;

/**
 * Вход на сайте: e-mail, телефон, логин; блокировка; восстановление пароля.
 */
class AccountAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_a_user_signs_in_with_the_email_and_lands_in_the_cabinet(): void
    {
        $user = $this->customer();

        $this->post(route('account.login.store'), ['login' => 'Buyer@Example.test', 'password' => 'secret-123'])
            ->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('account.index'))->assertOk()->assertSee('Покупатель Тестов');
    }

    public function test_the_phone_and_the_login_work_only_when_switched_on(): void
    {
        $user = $this->customer(['phone' => '+7 (900) 123-45-67', 'login' => 'buyer']);

        // По умолчанию входят только по e-mail.
        $this->post(route('account.login.store'), ['login' => '89001234567', 'password' => 'secret-123'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->accountSettings(['fields' => [
            'email' => ['show' => true, 'required' => true, 'login' => true],
            'phone' => ['show' => true, 'required' => false, 'login' => true],
            'login' => ['show' => true, 'required' => false, 'login' => true],
        ]]);

        $this->post(route('account.login.store'), ['login' => '8 900 123 45 67', 'password' => 'secret-123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $this->post(route('account.logout'));
        $this->post(route('account.login.store'), ['login' => 'buyer', 'password' => 'secret-123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_form_is_closed_after_ten_failures(): void
    {
        $this->customer();

        foreach (range(1, 10) as $_) {
            $this->post(route('account.login.store'), ['login' => 'buyer@example.test', 'password' => 'wrong']);
        }

        // Даже верный пароль теперь не пускает.
        $this->post(route('account.login.store'), ['login' => 'buyer@example.test', 'password' => 'secret-123'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertStringContainsString('Слишком много', session('errors')->first('login'));
    }

    public function test_a_blocked_user_cannot_sign_in(): void
    {
        $this->customer(['is_active' => false]);

        $this->post(route('account.login.store'), ['login' => 'buyer@example.test', 'password' => 'secret-123'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_an_unconfirmed_email_keeps_the_door_shut_when_confirmation_is_on(): void
    {
        $this->accountSettings(['email_verification' => true]);
        $this->customer(['email_verified_at' => null]);

        $this->post(route('account.login.store'), ['login' => 'buyer@example.test', 'password' => 'secret-123'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
        Mail::assertSent(FormMessage::class, fn (FormMessage $mail) => $mail->hasTo('buyer@example.test'));
    }

    public function test_guests_are_sent_to_the_login_and_back(): void
    {
        $user = $this->customer();

        $this->get(route('account.index'))->assertRedirect(route('account.login'));

        $this->post(route('account.login.store'), ['login' => 'buyer@example.test', 'password' => 'secret-123'])
            ->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_site_user_never_gets_into_the_panel(): void
    {
        $this->actingAs($this->customer())->get('/admin')->assertForbidden();
    }

    public function test_a_password_reset_link_works_once(): void
    {
        $user = $this->customer();

        $this->post(route('account.password.send'), ['email' => 'buyer@example.test'])->assertSessionHas('account.status');

        $link = null;
        Mail::assertSent(FormMessage::class, function (FormMessage $mail) use (&$link): bool {
            preg_match('~https?://\S+~', $mail->body, $match);
            $link = $match[0] ?? null;

            return $mail->hasTo('buyer@example.test');
        });

        $this->get($link)->assertOk()->assertSee('Новый пароль');

        $this->post($link, ['password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123'])
            ->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Пароль сменился — та же ссылка больше не работает.
        $this->post(route('account.logout'));
        $this->get($link)->assertRedirect(route('account.password.forgot'));
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_letter(): void
    {
        $this->post(route('account.password.send'), ['email' => 'nobody@example.test'])->assertSessionHas('account.status');

        Mail::assertNothingSent();
    }

    public function test_a_forged_link_is_refused(): void
    {
        $user = $this->customer();
        $link = AccountLinks::password($user);

        $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();
        $this->get(route('account.password.edit', ['id' => $user->id, 'hash' => 'abc']))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function customer(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'name' => 'Покупатель Тестов',
            'email' => 'buyer@example.test',
            'password' => 'secret-123',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function accountSettings(array $values): void
    {
        Nexor::modules()->updateSettings('account', $values);
    }
}
