<?php

namespace Nexor\Account;

use Nexor\Cms\Support\Modules\Module;

/**
 * Модуль «Личный кабинет»: регистрация и вход на сайте, профиль и заказы.
 */
class AccountModule extends Module
{
    public const VERSION = '0.1.0';

    public function code(): string
    {
        return 'account';
    }

    public function name(): string
    {
        return 'Личный кабинет';
    }

    public function description(): string
    {
        return 'Регистрация и вход на сайте, профиль, смена пароля и e-mail, заказы покупателя.';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function permissions(): array
    {
        return [
            'account' => [
                'label' => 'Личный кабинет',
                'sort' => 850,
                'items' => [
                    'account.settings.view' => 'Просмотр настроек кабинета',
                    'account.settings.update' => 'Изменение настроек кабинета',
                ],
            ],
        ];
    }

    public function panelAssets(): ?array
    {
        $root = dirname(__DIR__);

        return [
            'dist' => $root.'/dist',
            'script' => 'panel.js',
            'source' => $root.'/resources/js/panel.js',
        ];
    }

    public function apiRoutes(): ?string
    {
        return dirname(__DIR__).'/routes/api.php';
    }

    public function webRoutes(): ?string
    {
        return dirname(__DIR__).'/routes/web.php';
    }

    public function defaultSettings(): array
    {
        return [
            // Адрес кабинета на сайте: /personal, /personal/login и т. д.
            'path' => 'personal',
            'registration' => true,
            'email_verification' => false,
            'agreement' => false,
            'agreement_id' => null,
            // Как у форм обратной связи: { captcha, yandex, google, nexor }.
            'protection' => ['captcha' => 'none'],
            // Базовые поля; поля пользователей — ключами `field:<код>`.
            'fields' => [
                'name' => ['show' => true, 'required' => true],
                'email' => ['show' => true, 'required' => true, 'login' => true],
                'phone' => ['show' => false, 'required' => false, 'login' => false],
                'login' => ['show' => false, 'required' => false, 'login' => false],
            ],
            // Разделы кабинета, которые можно выключить.
            'sections' => ['orders' => true],
            // Заказ без регистрации заводит аккаунт и шлёт ссылку «задать пароль».
            'guest_accounts' => true,
        ];
    }
}
