<?php

namespace Nexor\Account\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * Подписанные ссылки из писем: подтверждение e-mail, пароль, смена e-mail.
 *
 * Своей таблицы токенов нет. Ссылка подписана ключом приложения и живёт
 * ограниченное время, а одноразовой её делает отпечаток: в ссылку входит хеш
 * текущего пароля (или адреса). Сменили пароль — старая ссылка не сработает.
 */
class AccountLinks
{
    public const VERIFY_DAYS = 3;

    public const PASSWORD_MINUTES = 60;

    public const CREATED_DAYS = 7;

    public const EMAIL_MINUTES = 60;

    public static function verify(Model $user): string
    {
        return URL::temporarySignedRoute('account.verify', now()->addDays(self::VERIFY_DAYS), [
            'id' => $user->getKey(),
            'hash' => self::print((string) $user->email),
        ]);
    }

    /**
     * Ссылка «задать пароль»: из восстановления — на час, из письма о
     * созданном при заказе аккаунте — на неделю.
     */
    public static function password(Model $user, bool $created = false): string
    {
        $expires = $created ? now()->addDays(self::CREATED_DAYS) : now()->addMinutes(self::PASSWORD_MINUTES);

        return URL::temporarySignedRoute('account.password.edit', $expires, [
            'id' => $user->getKey(),
            'hash' => self::passwordPrint($user),
        ]);
    }

    public static function email(Model $user, string $email): string
    {
        return URL::temporarySignedRoute('account.email.confirm', now()->addMinutes(self::EMAIL_MINUTES), [
            'id' => $user->getKey(),
            'email' => $email,
            'hash' => self::print((string) $user->email),
        ]);
    }

    public static function matchesEmail(Model $user, string $hash): bool
    {
        return hash_equals(self::print((string) $user->email), $hash);
    }

    public static function matchesPassword(Model $user, string $hash): bool
    {
        return hash_equals(self::passwordPrint($user), $hash);
    }

    protected static function passwordPrint(Model $user): string
    {
        return self::print($user->getAuthPassword().'|'.$user->email);
    }

    protected static function print(string $value): string
    {
        return substr(hash_hmac('sha256', mb_strtolower($value), (string) config('app.key')), 0, 32);
    }
}
