<?php

namespace Nexor\Account;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Nexor\Account\Console\InstallCommand;
use Nexor\Account\Http\Middleware\Authenticate;
use Nexor\Account\Http\Middleware\OrdersSection;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\Accounts;
use Nexor\Account\Support\AccountSections;
use Nexor\Account\Support\LoginIdentifier;
use Nexor\Cms\Support\Nexor;
use Nexor\Shop\Models\Order;
use Throwable;

class AccountServiceProvider extends ServiceProvider
{
    /** Есть ли у пользователей колонка phone_digits — миграция могла ещё не пройти. */
    protected static ?bool $phoneColumn = null;

    public function register(): void
    {
        $this->mergeConfigFrom($this->path('config/nexor-account.php'), 'nexor-account');

        // До boot() ядра — оно подключит маршруты модуля. Не прямо здесь:
        // по алфавиту этот провайдер регистрируется раньше ядра, и менеджер
        // модулей ещё не общий — регистрация потерялась бы.
        $this->app->booting(fn () => Nexor::modules()->register(new AccountModule));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom($this->path('database/migrations'));
        $this->loadViewsFrom($this->path('resources/views'), 'nexor-account');

        // <x-nexor-account::link /> — «Войти» или «Кабинет» в шапке сайта.
        // Опубликованные копии компонентов важнее пакетных.
        $published = resource_path('views/vendor/nexor-account/components');

        if (is_dir($published)) {
            Blade::anonymousComponentPath($published, 'nexor-account');
        }

        Blade::anonymousComponentPath($this->path('resources/views/components'), 'nexor-account');

        $router = $this->app['router'];
        $router->aliasMiddleware('nexor-account.auth', Authenticate::class);
        $router->aliasMiddleware('nexor-account.orders', OrdersSection::class);

        $this->syncPhoneDigits();
        $this->createAccountsFromGuestOrders();
        $this->registerSections();

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class]);

            $this->publishes([
                $this->path('config/nexor-account.php') => config_path('nexor-account.php'),
            ], 'nexor-account-config');

            // Свои шаблоны страниц кабинета: обновление модуля их не тронет.
            $this->publishes([
                $this->path('resources/views') => resource_path('views/vendor/nexor-account'),
            ], 'nexor-account-views');
        }
    }

    /**
     * Телефон для входа держится в одном виде (только цифры) — при любом
     * сохранении пользователя: из кабинета, панели или импорта.
     */
    protected function syncPhoneDigits(): void
    {
        $model = Nexor::userModel();

        $model::saving(function (Model $user): void {
            if (! self::hasPhoneColumn() || ! $user->isDirty('phone')) {
                return;
            }

            $digits = LoginIdentifier::phoneDigits($user->phone);
            $user->setAttribute('phone_digits', $digits === '' ? null : $digits);
        });
    }

    /**
     * Заказ без входа заводит аккаунт — после сохранения заказа целиком.
     */
    protected function createAccountsFromGuestOrders(): void
    {
        if (! class_exists(Order::class)) {
            return;
        }

        Event::listen('eloquent.created: '.Order::class, function (Model $order): void {
            if (! Nexor::feature('account') || $order->getAttribute('user_id') !== null) {
                return;
            }

            DB::afterCommit(fn () => Accounts::fromGuestOrder($order));
        });
    }

    protected function registerSections(): void
    {
        AccountSections::register('profile', 'Профиль', fn (): string => route('account.index'), 100, active: 'account.index');

        AccountSections::register(
            'orders',
            'Мои заказы',
            fn (): string => route('account.orders'),
            200,
            fn (): bool => Accounts::shopInstalled() && Account::section('orders'),
            'account.orders*',
        );
    }

    protected static function hasPhoneColumn(): bool
    {
        // Запоминаем только «колонка есть»: до миграции ответ ещё поменяется.
        if (self::$phoneColumn) {
            return true;
        }

        try {
            return self::$phoneColumn = Schema::hasColumn('users', 'phone_digits');
        } catch (Throwable) {
            return false;
        }
    }

    protected function path(string $relative): string
    {
        return dirname(__DIR__).'/'.$relative;
    }
}
