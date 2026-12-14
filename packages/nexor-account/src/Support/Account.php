<?php

namespace Nexor\Account\Support;

use Illuminate\Support\Collection;
use Nexor\Cms\Models\UserField;
use Nexor\Cms\Support\Nexor;
use Throwable;

/**
 * Настройки кабинета и то, что из них следует.
 */
class Account
{
    /** Базовые поля пользователя в порядке показа. */
    public const BASE_FIELDS = ['name' => 'Имя', 'email' => 'E-mail', 'phone' => 'Телефон', 'login' => 'Логин'];

    /** Поля, которыми можно входить. */
    public const LOGIN_FIELDS = ['email', 'phone', 'login'];

    /** Типы полей пользователей, которые можно спросить при регистрации. */
    public const REGISTRABLE_TYPES = ['string', 'text', 'html', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'color', 'select'];

    /** Роли, которые модуль заводит сам. */
    public const ROLE_USER = 'user';

    public const ROLE_WHOLESALE = 'wholesale';

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        try {
            return Nexor::modules()->settings('account');
        } catch (Throwable) {
            // До миграций таблицы модулей нет — работаем на умолчаниях.
            return Nexor::modules()->find('account')?->defaultSettings() ?? [];
        }
    }

    public static function path(): string
    {
        $path = trim((string) (self::settings()['path'] ?? 'personal'), '/');

        return $path === '' ? 'personal' : $path;
    }

    public static function registrationOpen(): bool
    {
        return (bool) (self::settings()['registration'] ?? true);
    }

    public static function verifiesEmail(): bool
    {
        return (bool) (self::settings()['email_verification'] ?? false);
    }

    public static function section(string $code): bool
    {
        return (bool) (self::settings()['sections'][$code] ?? true);
    }

    /**
     * Настройка поля: показывать при регистрации, обязательно, вход по нему.
     *
     * E-mail показывается и обязателен всегда: на него приходят подтверждение,
     * восстановление пароля и письма о заказах.
     *
     * @return array{show: bool, required: bool, login: bool}
     */
    public static function field(string $code): array
    {
        $stored = self::settings()['fields'][$code] ?? [];

        $field = [
            'show' => (bool) ($stored['show'] ?? false),
            'required' => (bool) ($stored['required'] ?? false),
            'login' => in_array($code, self::LOGIN_FIELDS, true) && (bool) ($stored['login'] ?? false),
        ];

        if ($code === 'email') {
            $field['show'] = $field['required'] = true;
        }

        // Обязательное поле, которого нет в форме, заполнить нельзя.
        $field['required'] = $field['required'] && $field['show'];

        return $field;
    }

    /**
     * Чем можно входить: e-mail, телефон, логин. Хоть что-то — всегда: e-mail.
     *
     * @return array<int, string>
     */
    public static function loginFields(): array
    {
        $fields = array_values(array_filter(self::LOGIN_FIELDS, fn (string $code): bool => self::field($code)['login']));

        return $fields === [] ? ['email'] : $fields;
    }

    /**
     * Подпись поля входа: «E-mail или логин», «Телефон, e-mail или логин».
     */
    public static function loginLabel(): string
    {
        $names = array_map(fn (string $code): string => mb_strtolower(self::BASE_FIELDS[$code]), self::loginFields());
        $names[0] = mb_strtoupper(mb_substr($names[0], 0, 1)).mb_substr($names[0], 1);

        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' или '.$last;
    }

    /**
     * Поля пользователей, которые вообще можно спросить при регистрации:
     * одно значение простого типа. Файлы, привязки и списки значений
     * заполняются уже в панели.
     *
     * @return Collection<int, UserField>
     */
    public static function registrableUserFields(): Collection
    {
        try {
            return UserField::query()->active()->ordered()->get()
                ->filter(fn (UserField $field): bool => ! $field->is_multiple && in_array($field->type->value, self::REGISTRABLE_TYPES, true))
                ->values();
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Поля пользователей, которые показываются при регистрации.
     *
     * @return Collection<int, UserField>
     */
    public static function registrationUserFields(): Collection
    {
        return self::registrableUserFields()
            ->filter(fn (UserField $field): bool => self::field('field:'.$field->code)['show'])
            ->values();
    }
}
