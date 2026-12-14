<?php

namespace Nexor\Account\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Nexor\Cms\Models\Role;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\Nexor;
use Nexor\Shop\Models\Order;
use Throwable;

/**
 * Аккаунты посетителей сайта: создание, подтверждение, привязка заказов, удаление.
 */
class Accounts
{
    /**
     * Роли «Пользователь» и «Оптовик»: без права «Доступ в админку».
     */
    public static function ensureRoles(): void
    {
        $roles = [
            Account::ROLE_USER => ['name' => 'Пользователь', 'description' => 'Зарегистрировался на сайте. В панель управления не входит.', 'sort' => 900],
            Account::ROLE_WHOLESALE => ['name' => 'Оптовик', 'description' => 'Покупатель с оптовыми условиями. Выдаётся вручную.', 'sort' => 910],
        ];

        foreach ($roles as $code => $role) {
            Role::query()->firstOrCreate(['code' => $code], $role + ['is_system' => true]);
        }
    }

    /**
     * Новый аккаунт с ролью «Пользователь».
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function create(array $attributes, ?string $password): Model
    {
        self::ensureRoles();

        $user = Nexor::newUser();
        $user->forceFill([
            'name' => $attributes['name'] ?? '',
            'email' => $attributes['email'],
            'phone' => $attributes['phone'] ?? null,
            'login' => $attributes['login'] ?? null,
            'is_active' => true,
            'is_super_admin' => false,
            // Без пароля (аккаунт из заказа) — случайный: войти можно только
            // по ссылке «задать пароль» или через восстановление.
            'password' => $password ?? Str::random(40),
        ])->save();

        $role = Role::query()->where('code', Account::ROLE_USER)->first();

        if ($role) {
            $user->roles()->syncWithoutDetaching([$role->getKey()]);
        }

        return $user;
    }

    /**
     * Адрес подтверждён: отмечаем и забираем заказы, оформленные на него без входа.
     */
    public static function verified(Model $user): void
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        self::claimGuestOrders($user);
    }

    /**
     * Заказы без аккаунта с тем же e-mail — только для подтверждённого адреса:
     * иначе чужие заказы увидел бы тот, кто просто вписал чужую почту.
     */
    public static function claimGuestOrders(Model $user): int
    {
        if ($user->email_verified_at === null || ! self::shopInstalled()) {
            return 0;
        }

        $claimed = 0;
        $email = mb_strtolower((string) $user->email);

        Order::query()
            ->whereNull('user_id')
            ->orderBy('id')
            ->each(function ($order) use ($user, $email, &$claimed): void {
                if (mb_strtolower((string) $order->customerValue('EMAIL')) === $email) {
                    $order->forceFill(['user_id' => $user->getKey()])->save();
                    $claimed++;
                }
            });

        return $claimed;
    }

    /**
     * Заказ без входа: заводим аккаунт на e-mail покупателя и шлём ссылку
     * «задать пароль». Есть аккаунт с подтверждённым адресом — заказ сразу его.
     */
    public static function fromGuestOrder(object $order): void
    {
        if ($order->user_id !== null || ! (Account::settings()['guest_accounts'] ?? true)) {
            return;
        }

        $email = trim((string) $order->customerValue('EMAIL'));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            $user = Nexor::userModel()::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

            if ($user !== null) {
                self::claimGuestOrders($user);

                return;
            }

            $user = DB::transaction(fn (): Model => self::create([
                'name' => $order->customerValue('NAME') ?? $order->customerValue('FIO') ?? '',
                'email' => $email,
                'phone' => $order->customerValue('PHONE'),
            ], null));

            ActivityLogger::created($user, 'Аккаунт создан при заказе №'.$order->number);

            AccountMailer::send($user, AccountMailer::CREATED, ['link' => AccountLinks::password($user, created: true)]);
        } catch (Throwable $exception) {
            // Заказ уже оформлен — аккаунт лишь удобство, ронять из-за него нельзя.
            report($exception);
        }
    }

    /**
     * Удаление по просьбе пользователя: личные данные стираются, заказы
     * остаются (их положено хранить), но больше ни с кем не связаны.
     */
    public static function delete(Model $user): void
    {
        DB::transaction(function () use ($user): void {
            if (self::shopInstalled()) {
                Order::query()->where('user_id', $user->getKey())->update(['user_id' => null]);
            }

            if ($user->avatar) {
                Storage::disk(Nexor::disk())->delete($user->avatar);
            }

            DB::table('user_field_values')->where('user_id', $user->getKey())->delete();
            $user->roles()->detach();

            $user->forceFill([
                'name' => 'Удалённый пользователь',
                'email' => 'deleted-'.$user->getKey().'-'.Str::lower(Str::random(6)).'@deleted.invalid',
                'login' => null,
                'phone' => null,
                'avatar' => null,
                'is_active' => false,
                'password' => Str::random(40),
                'remember_token' => null,
            ])->save();

            $user->delete();
        });
    }

    public static function shopInstalled(): bool
    {
        return class_exists(Order::class) && Nexor::feature('shop');
    }
}
