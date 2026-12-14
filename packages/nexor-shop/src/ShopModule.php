<?php

namespace Nexor\Shop;

use Nexor\Cms\Enums\License;
use Nexor\Cms\Support\Modules\Module;

/**
 * Модуль «Магазин»: корзина, промокоды, оформление и заказы.
 */
class ShopModule extends Module
{
    public const VERSION = '0.2.19';

    public function code(): string
    {
        return 'shop';
    }

    public function name(): string
    {
        return 'Магазин';
    }

    public function description(): string
    {
        return 'Корзина Basic и Ultimate, промокоды, оформление заказа, оплата картой и раздел «Заказы».';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * Ключ `license` ядру 0.4 не нужен — редакция одна. Он оставлен для ядра
     * 0.3: оно читает его у каждой функции и без него падает.
     */
    public function features(): array
    {
        return [
            'shop.cart.basic' => ['label' => 'Корзина Basic: цена без остатков, форма заказа в корзине', 'license' => License::Lite],
            'shop.cart.ultimate' => ['label' => 'Корзина Ultimate: учёт остатков', 'license' => License::Lite],
            'shop.promocodes' => ['label' => 'Промокоды', 'license' => License::Lite],
            'shop.checkout' => ['label' => 'Оформление заказа: доставка и оплата', 'license' => License::Lite],
        ];
    }

    public function permissions(): array
    {
        return [
            'shop_orders' => [
                'label' => 'Магазин: заказы',
                'sort' => 800,
                'items' => [
                    'shop.orders.view' => 'Просмотр заказов',
                    'shop.orders.update' => 'Изменение заказов',
                    'shop.orders.delete' => 'Удаление заказов',
                ],
            ],
            'shop_payments' => [
                'label' => 'Магазин: оплата',
                'sort' => 805,
                'items' => [
                    'shop.payments.refund' => 'Возврат денег покупателю',
                ],
            ],
            'shop_cart' => [
                'label' => 'Магазин: корзина',
                'sort' => 810,
                'items' => [
                    'shop.cart.view' => 'Просмотр настроек корзины',
                    'shop.cart.update' => 'Изменение настроек корзины и полей заказа',
                ],
            ],
            'shop_promocodes' => [
                'label' => 'Магазин: промокоды',
                'sort' => 820,
                'items' => [
                    'shop.promocodes.view' => 'Просмотр промокодов',
                    'shop.promocodes.create' => 'Создание промокодов',
                    'shop.promocodes.update' => 'Изменение промокодов',
                    'shop.promocodes.delete' => 'Удаление промокодов',
                ],
            ],
            'shop_checkout' => [
                'label' => 'Магазин: оформление',
                'sort' => 830,
                'items' => [
                    'shop.checkout.view' => 'Просмотр способов доставки и оплаты',
                    'shop.checkout.update' => 'Изменение способов доставки и оплаты',
                ],
            ],
        ];
    }

    public function panelAssets(): ?array
    {
        $root = dirname(__DIR__);

        return [
            'dist' => $root.'/dist',
            // Своего CSS нет: утилиты страниц магазина собираются в стили ядра.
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
            'edition' => 'basic',
            'display' => 'offcanvas',
            // Выезжающая корзина открывается сама при добавлении товара.
            'open_on_add' => true,
            // Если не открывается — как сказать «добавлено»: button или toast.
            'added_feedback' => 'button',
            'currency' => 'RUB',
            // Курсы к валюте магазина: «1 USD = 90 ₽». rates_base — к какой
            // валюте их вводили; сменилась валюта — курсы надо ввести заново.
            'rates' => [],
            'rates_base' => 'RUB',
            'notify_admin' => true,
            'admin_email' => '',
            'notify_customer' => true,
            // Telegram: токен бота хранится зашифрованным.
            'telegram_enabled' => false,
            'telegram_token' => '',
            'telegram_chat_id' => '',
            // Чеки 54-ФЗ: состав заказа уходит в платёж, ЮKassa бьёт чек сама.
            'receipts_enabled' => false,
            // Система налогообложения продавца (1 — ОСН, 2 — УСН доходы, ...).
            'tax_system_code' => 1,
            // Ставка НДС товаров и доставки (1 — без НДС, 4 — 20%).
            'vat_code' => 1,
            'delivery_vat_code' => 1,
            'payment_subject' => 'commodity',
            'payment_mode' => 'full_payment',
        ];
    }
}
