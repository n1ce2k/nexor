<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Nexor\Account\Support\AccountLinks;
use Nexor\Cms\Mail\FormMessage;
use Nexor\Cms\Support\Nexor;
use Nexor\Shop\Models\Order;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Кабинет: профиль, пароль, e-mail, удаление, заказы и аккаунт из заказа.
 */
class AccountCabinetTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->user = User::factory()->create([
            'name' => 'Покупатель',
            'email' => 'buyer@example.test',
            'password' => 'secret-123',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_the_profile_is_saved(): void
    {
        $this->actingAs($this->user)->put(route('account.profile.update'), [
            'name' => 'Иван Петров',
            'phone' => '+7 900 555-44-33',
        ])->assertSessionHas('account.status');

        $this->user->refresh();

        $this->assertSame('Иван Петров', $this->user->name);
        $this->assertSame('79005554433', $this->user->phone_digits);
    }

    public function test_the_password_changes_only_with_the_current_one(): void
    {
        $this->actingAs($this->user)->put(route('account.profile.password'), [
            'current_password' => 'wrong',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($this->user)->put(route('account.profile.password'), [
            'current_password' => 'secret-123',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertSessionHas('account.status');

        $this->assertTrue(Hash::check('new-secret-123', $this->user->fresh()->password));
    }

    public function test_a_new_email_works_only_after_the_link(): void
    {
        $this->actingAs($this->user)->post(route('account.profile.email'), [
            'email' => 'fresh@example.test',
            'current_password' => 'secret-123',
        ])->assertSessionHas('account.status');

        // Пока по ссылке не перешли — адрес прежний.
        $this->assertSame('buyer@example.test', $this->user->fresh()->email);
        Mail::assertSent(FormMessage::class, fn (FormMessage $mail) => $mail->hasTo('fresh@example.test'));

        $this->get(AccountLinks::email($this->user, 'fresh@example.test'))->assertRedirect(route('account.index'));

        $this->assertSame('fresh@example.test', $this->user->fresh()->email);
    }

    public function test_the_account_is_deleted_but_its_orders_stay(): void
    {
        $order = Order::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->delete(route('account.profile.destroy'), ['current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('delete', 'current_password');

        $this->actingAs($this->user)->delete(route('account.profile.destroy'), ['current_password' => 'secret-123'])
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $this->user->id]);
        $this->assertDatabaseMissing('users', ['email' => 'buyer@example.test']);
        $this->assertModelExists($order);
        $this->assertNull($order->fresh()->user_id);
    }

    public function test_an_administrator_cannot_delete_themselves_from_the_cabinet(): void
    {
        $admin = $this->adminWith();

        $this->actingAs($admin)->delete(route('account.profile.destroy'), ['current_password' => 'password'])
            ->assertSessionHasErrorsIn('delete', 'current_password');

        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
    }

    public function test_only_own_orders_are_visible(): void
    {
        $mine = Order::factory()->create(['user_id' => $this->user->id]);
        $theirs = Order::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->get(route('account.orders'))
            ->assertOk()
            ->assertSee('№'.$mine->number)
            ->assertDontSee('№'.$theirs->number);

        $this->actingAs($this->user)->get(route('account.orders.show', $mine->id))->assertOk()->assertSee('Заказ №'.$mine->number);
        $this->actingAs($this->user)->get(route('account.orders.show', $theirs->id))->assertNotFound();
    }

    public function test_the_orders_section_can_be_switched_off(): void
    {
        Nexor::modules()->updateSettings('account', ['sections' => ['orders' => false]]);

        $this->actingAs($this->user)->get(route('account.orders'))->assertNotFound();
        $this->actingAs($this->user)->get(route('account.index'))->assertOk()->assertDontSee('Мои заказы');
    }

    public function test_a_guest_order_creates_an_account_with_a_set_password_link(): void
    {
        $order = Order::factory()->create(['customer' => [
            ['code' => 'NAME', 'name' => 'ФИО', 'value' => 'Гость Заказов'],
            ['code' => 'EMAIL', 'name' => 'E-mail', 'value' => 'guest@example.test'],
        ]]);

        $guest = User::query()->where('email', 'guest@example.test')->firstOrFail();

        $this->assertSame('Гость Заказов', $guest->name);
        $this->assertNull($guest->email_verified_at);
        // Адрес не подтверждён — заказ пока ничей.
        $this->assertNull($order->fresh()->user_id);

        $link = null;
        Mail::assertSent(FormMessage::class, function (FormMessage $mail) use (&$link): bool {
            preg_match('~https?://\S+~', $mail->body, $match);
            $link = $match[0] ?? null;

            return $mail->hasTo('guest@example.test');
        });

        $this->post($link, ['password' => 'guest-secret-1', 'password_confirmation' => 'guest-secret-1'])
            ->assertRedirect(route('account.index'));

        // Ссылка из письма подтвердила адрес — заказ теперь его.
        $this->assertAuthenticatedAs($guest);
        $this->assertSame($guest->id, $order->fresh()->user_id);
    }

    public function test_an_order_of_a_verified_customer_joins_their_account(): void
    {
        $order = Order::factory()->create(['customer' => [
            ['code' => 'EMAIL', 'name' => 'E-mail', 'value' => 'BUYER@example.test'],
        ]]);

        $this->assertSame($this->user->id, $order->fresh()->user_id);
        Mail::assertNothingSent();
    }

    public function test_the_header_link_says_login_or_cabinet(): void
    {
        $this->assertStringContainsString('Войти', Blade::render('<x-nexor-account::link />'));

        $this->actingAs($this->user);

        $this->assertStringContainsString('Личный кабинет', Blade::render('<x-nexor-account::link class="x" />'));
    }
}
