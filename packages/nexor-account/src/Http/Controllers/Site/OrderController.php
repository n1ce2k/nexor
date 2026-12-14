<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Nexor\Account\Support\AccountSections;
use Nexor\Shop\Enums\OrderPaymentStatus;
use Nexor\Shop\Enums\OrderStatus;
use Nexor\Shop\Models\Order;
use Nexor\Shop\Support\Payments\Payments;

/**
 * «Мои заказы» — только при включённом магазине и разделе в настройках.
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('nexor-account::pages.orders', [
            'orders' => Order::query()
                ->where('user_id', $request->user()->getKey())
                ->latest('id')
                ->paginate(20),
            'sections' => AccountSections::all(),
        ]);
    }

    public function show(Request $request, int $order): View
    {
        // Чужой заказ — как несуществующий: номер не должен ничего выдавать.
        $found = Order::query()
            ->where('user_id', $request->user()->getKey())
            ->with('items')
            ->findOrFail($order);

        return view('nexor-account::pages.order', [
            'order' => $found,
            'payUrl' => $this->payUrl($found),
            'sections' => AccountSections::all(),
        ]);
    }

    /**
     * Ссылка «Оплатить», если заказ ждёт оплаты картой.
     */
    protected function payUrl(Order $order): ?string
    {
        $unpaid = in_array($order->payment_status, [OrderPaymentStatus::Unpaid, OrderPaymentStatus::Pending], true)
            && $order->status !== OrderStatus::Cancelled;

        if (! $unpaid || ! class_exists(Payments::class) || ! $order->paymentMethod || ! Payments::ready($order->paymentMethod)) {
            return null;
        }

        return URL::signedRoute('shop.payment.pay', ['order' => $order->getKey()]);
    }
}
