<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Nexor\Account\Support\AccountLinks;
use Nexor\Cms\Enums\PropertyType;
use Nexor\Cms\Mail\FormMessage;
use Nexor\Cms\Models\Agreement;
use Nexor\Cms\Models\UserField;
use Nexor\Cms\Support\Nexor;
use Nexor\Cms\Support\UserFields;
use Tests\TestCase;

/**
 * Регистрация: поля и обязательность из настроек, роль, согласие, подтверждение.
 */
class AccountRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_a_visitor_registers_and_gets_the_user_role(): void
    {
        $this->post(route('account.register.store'), $this->form())->assertRedirect(route('account.index'));

        $user = User::query()->where('email', 'new@example.test')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['user'], $user->roles()->pluck('code')->all());
        $this->assertFalse($user->is_super_admin);
        $this->assertFalse($user->hasPermission('admin.access'));
    }

    public function test_the_password_must_be_eight_characters_long(): void
    {
        $this->post(route('account.register.store'), $this->form(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_fields_follow_the_settings(): void
    {
        UserField::factory()->create(['code' => 'COMPANY', 'name' => 'Компания', 'type' => PropertyType::String]);

        Nexor::modules()->updateSettings('account', ['fields' => [
            'name' => ['show' => true, 'required' => true],
            'email' => ['show' => true, 'required' => true, 'login' => true],
            'phone' => ['show' => true, 'required' => true, 'login' => true],
            'login' => ['show' => false, 'required' => false],
            'field:COMPANY' => ['show' => true, 'required' => true],
        ]]);

        $this->get(route('account.register'))->assertOk()->assertSee('Телефон')->assertSee('Компания')->assertDontSee('name="login"', false);

        $this->post(route('account.register.store'), $this->form())->assertSessionHasErrors(['phone', 'fields.COMPANY']);

        $this->post(route('account.register.store'), $this->form(['phone' => '+7 900 111-22-33', 'fields' => ['COMPANY' => 'ООО Ромашка']]))
            ->assertRedirect(route('account.index'));

        $user = User::query()->where('email', 'new@example.test')->firstOrFail();

        $this->assertSame('79001112233', $user->phone_digits);
        $this->assertSame('ООО Ромашка', UserFields::forForm($user)['COMPANY'] ?? null);

        // Телефоном входят — второй такой же не пройдёт.
        $this->post(route('account.logout'));
        $this->post(route('account.register.store'), $this->form(['email' => 'other@example.test', 'phone' => '8 (900) 111-22-33', 'fields' => ['COMPANY' => 'Х']]))
            ->assertSessionHasErrors('phone');
    }

    public function test_a_login_of_digits_only_is_refused(): void
    {
        Nexor::modules()->updateSettings('account', ['fields' => [
            'email' => ['show' => true, 'required' => true, 'login' => true],
            'login' => ['show' => true, 'required' => true, 'login' => true],
        ]]);

        $this->post(route('account.register.store'), $this->form(['login' => '12345']))->assertSessionHasErrors('login');
    }

    public function test_the_agreement_is_required_when_switched_on(): void
    {
        $agreement = Agreement::factory()->create(['is_active' => true]);
        Nexor::modules()->updateSettings('account', ['agreement' => true, 'agreement_id' => $agreement->id]);

        $this->get(route('account.register'))->assertOk()->assertSee($agreement->name);

        $this->post(route('account.register.store'), $this->form())->assertSessionHasErrors('agreement');
        $this->post(route('account.register.store'), $this->form(['agreement' => '1']))->assertRedirect(route('account.index'));
    }

    public function test_with_confirmation_the_account_waits_for_the_link(): void
    {
        Nexor::modules()->updateSettings('account', ['email_verification' => true]);

        $this->post(route('account.register.store'), $this->form())->assertRedirect(route('account.verify.notice'));

        $this->assertGuest();

        $user = User::query()->where('email', 'new@example.test')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Mail::assertSent(FormMessage::class, fn (FormMessage $mail) => $mail->hasTo('new@example.test'));

        $this->get(AccountLinks::verify($user))->assertRedirect(route('account.index'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_closed_registration_has_no_page(): void
    {
        Nexor::modules()->updateSettings('account', ['registration' => false]);

        $this->get(route('account.register'))->assertNotFound();
        $this->post(route('account.register.store'), $this->form())->assertNotFound();
        $this->get(route('account.login'))->assertOk()->assertDontSee('Зарегистрироваться');
    }

    public function test_the_nexor_captcha_guards_the_form(): void
    {
        Nexor::modules()->updateSettings('account', ['protection' => ['captcha' => 'nexor', 'nexor' => ['length' => 5]]]);

        $this->get(route('account.register'))->assertOk()->assertSee('Код с картинки');

        $this->post(route('account.register.store'), $this->form(['captcha_id' => 'x', 'captcha_answer' => 'WRONG']))
            ->assertSessionHasErrors('captcha');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_the_module_switched_off_hides_every_page(): void
    {
        Nexor::modules()->setEnabled('account', false);

        $this->get(route('account.login'))->assertNotFound();
        $this->get(route('account.register'))->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Новый Покупатель',
            'email' => 'new@example.test',
            'password' => 'secret-123',
            'password_confirmation' => 'secret-123',
        ];
    }
}
