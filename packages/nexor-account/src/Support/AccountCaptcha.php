<?php

namespace Nexor\Account\Support;

use Nexor\Cms\Support\Captcha\NexorCaptcha;
use Nexor\Cms\Support\FormCaptcha;

/**
 * Капча регистрации и восстановления пароля — те же три, что у форм
 * обратной связи. Настройки лежат в настройках модуля, ключ `protection`.
 */
class AccountCaptcha
{
    public static function active(): ?string
    {
        $name = Account::settings()['protection']['captcha'] ?? FormCaptcha::NONE;

        return array_key_exists($name, FormCaptcha::drivers()) ? $name : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function settings(string $name): array
    {
        return FormCaptcha::driver($name)->settings(Account::settings()['protection'][$name] ?? []);
    }

    /**
     * Для панели: секреты маской.
     *
     * @return array<string, mixed>
     */
    public static function forPanel(): array
    {
        $panel = ['captcha' => self::active() ?? FormCaptcha::NONE];

        foreach (array_keys(FormCaptcha::drivers()) as $name) {
            $panel[$name] = FormCaptcha::driver($name)->forPanel(self::settings($name));
        }

        return $panel;
    }

    /**
     * Что сохранить из панели: маска секрета — «не менять».
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function fromInput(array $input): array
    {
        return FormCaptcha::fromInput($input, Account::settings()['protection'] ?? []);
    }

    /**
     * Данные для шаблона на сайте или null, если капчи нет.
     *
     * @return array{provider: string, options: array<string, mixed>, errorKey: string, refreshUrl: string|null}|null
     */
    public static function viewData(): ?array
    {
        $name = self::active();

        if ($name === null) {
            return null;
        }

        $challenge = $name === 'nexor' ? NexorCaptcha::challenge(self::settings('nexor')) : null;

        return [
            'provider' => $name,
            'options' => FormCaptcha::driver($name)->viewData(self::settings($name), $challenge),
            'errorKey' => FormCaptcha::ERROR_KEY,
            'refreshUrl' => $name === 'nexor' ? route('account.captcha') : null,
        ];
    }

    /**
     * Новая задача Nexor Captcha; null — включена другая капча.
     */
    public static function challenge(): ?string
    {
        return self::active() === 'nexor' ? NexorCaptcha::challenge(self::settings('nexor')) : null;
    }

    /**
     * null — проверка пройдена (или капчи нет), иначе текст ошибки.
     *
     * @param  array{token?: string|null, id?: string|null, answer?: string|null}  $input
     */
    public static function verify(array $input, ?string $ip): ?string
    {
        $name = self::active();

        return $name === null ? null : FormCaptcha::driver($name)->verify(self::settings($name), $input, $ip);
    }
}
