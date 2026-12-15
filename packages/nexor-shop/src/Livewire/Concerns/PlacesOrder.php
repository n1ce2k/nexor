<?php

namespace Nexor\Shop\Livewire\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Nexor\Shop\Enums\OrderFieldType;
use Nexor\Shop\Models\OrderField;
use Nexor\Shop\Support\Cart;
use Nexor\Shop\Support\OrderPlacer;
use Nexor\Shop\Support\Payments\Payments;

/**
 * Форма заказа: поля из админки и отправка.
 */
trait PlacesOrder
{
    /** @var array<string, string|null> Значения полей по коду */
    public array $customer = [];

    /** Номер оформленного заказа — показываем «спасибо» вместо корзины. */
    public ?string $placedNumber = null;

    /** Ссылка на оплату, если способ принимает деньги онлайн. */
    public ?string $paymentUrl = null;

    public function mountPlacesOrder(): void
    {
        $this->customer += $this->blankCustomer();
    }

    /**
     * Чистая форма: вошедшему покупателю подставляем имя, телефон и e-mail из
     * его аккаунта, остальное — пустое. Править значения можно, аккаунт заказ
     * не меняет.
     *
     * @return array<string, string>
     */
    protected function blankCustomer(): array
    {
        $fields = $this->orderFields();
        $user = Auth::user();

        // Второе поле того же типа — «телефон получателя» — уже про другого человека.
        $known = $user === null ? [] : array_filter([
            'NAME' => $user->name ?? null,
            (string) $fields->firstWhere('type', OrderFieldType::Phone)?->code => $user->phone ?? null,
            (string) $fields->firstWhere('type', OrderFieldType::Email)?->code => $user->email ?? null,
        ]);

        return $fields
            ->mapWithKeys(fn (OrderField $field): array => [$field->code => (string) ($known[$field->code] ?? '')])
            ->all();
    }

    /**
     * @return Collection<int, OrderField>
     */
    protected function orderFields(): Collection
    {
        return OrderField::query()->active()->ordered()->get();
    }

    /**
     * @param  array<string, mixed>  $deliveryData  Выбор у службы доставки: город, тариф, пункт
     */
    protected function submitOrder(?int $deliveryId = null, ?int $paymentId = null, array $deliveryData = []): void
    {
        $this->resetErrorBag();

        $order = app(OrderPlacer::class)->place(Cart::current(), $this->customer, $deliveryId, $paymentId, $deliveryData);

        $this->placedNumber = (string) $order->number;
        $this->paymentUrl = Payments::ready($order->paymentMethod)
            ? URL::signedRoute('shop.payment.pay', ['order' => $order->id])
            : null;
        $this->customer = $this->blankCustomer();

        // Заказ очистил корзину — и в других вкладках тоже.
        $this->dispatch('cart-updated');
        $this->dispatch('cart-changed');

        // Способ может уводить на оплату сам, не показывая кнопку.
        if ($this->paymentUrl !== null && Payments::autoRedirect($order->paymentMethod)) {
            $this->redirect($this->paymentUrl);
        }
    }
}
