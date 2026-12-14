<?php

namespace Nexor\Account\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Nexor\Cms\Support\Nexor;

/**
 * Одно поле «E-mail, телефон или логин»: что ввели и чей это аккаунт.
 *
 * По виду строки: с «@» — e-mail, из цифр, пробелов, скобок, дефисов и «+» —
 * телефон, остальное — логин. Логин «@» не содержит, а из одних цифр его не
 * сделать (см. правила регистрации), поэтому спорных случаев нет.
 */
class LoginIdentifier
{
    /**
     * Чем выглядит ввод: email, phone или login.
     */
    public static function type(string $value): string
    {
        $value = trim($value);

        return match (true) {
            str_contains($value, '@') => 'email',
            preg_match('/^\+?[\d\s()\-]{7,}$/', $value) === 1 => 'phone',
            default => 'login',
        };
    }

    /**
     * Телефон в одном виде: только цифры, российская «8» в начале — как «7».
     * Пустая строка — телефона нет.
     */
    public static function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7'.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Аккаунт по введённому, если таким способом входить разрешено.
     *
     * @param  array<int, string>  $allowed  Разрешённые способы: email, phone, login.
     */
    public static function find(string $value, array $allowed): ?Model
    {
        $value = trim($value);
        $type = self::type($value);

        if ($value === '' || ! in_array($type, $allowed, true)) {
            return null;
        }

        /** @var Builder<Model> $query */
        $query = Nexor::userModel()::query();

        return match ($type) {
            'email' => $query->whereRaw('lower(email) = ?', [mb_strtolower($value)])->first(),
            'phone' => self::phoneDigits($value) === '' ? null : $query->where('phone_digits', self::phoneDigits($value))->first(),
            default => $query->where('login', $value)->first(),
        };
    }
}
