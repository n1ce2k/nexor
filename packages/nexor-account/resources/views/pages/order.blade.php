{{-- Один заказ покупателя. Приходит: $order, $payUrl (или null), $sections. --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Заказ №'.$order->number)

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Личный кабинет', route('account.index'));
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Мои заказы', route('account.orders'));
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Заказ №'.$order->number);
    }

    $money = fn ($value) => \Nexor\Shop\Support\Shop::format((float) $value);
    $quantity = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
@endphp

@section('content')
    <x-nexor-account::cabinet :title="'Заказ №'.$order->number" :sections="$sections">
        <div class="space-y-6">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-sm">
                <span>Оформлен <span class="font-medium text-slate-900">{{ $order->created_at?->format('d.m.Y H:i') }}</span></span>
                <span>Статус: <span class="font-medium text-slate-900">{{ $order->status->label() }}</span></span>
                <span>Оплата: <span class="font-medium text-slate-900">{{ $order->payment_status?->label() ?? '—' }}</span></span>

                @if ($payUrl)
                    <a href="{{ $payUrl }}"
                       class="ml-auto rounded-lg bg-brand-600 px-4 py-2 font-semibold text-white shadow-sm transition hover:bg-brand-700">
                        Оплатить заказ
                    </a>
                @endif
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-medium">Товар</th>
                            <th class="px-3 py-3 text-right font-medium">Цена</th>
                            <th class="px-3 py-3 text-right font-medium">Кол-во</th>
                            <th class="px-5 py-3 text-right font-medium">Сумма</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="px-5 py-3 text-slate-900">
                                    @if ($item->url)
                                        <a href="{{ $item->url }}" class="hover:text-brand-600 hover:underline">{{ $item->name }}</a>
                                    @else
                                        {{ $item->name }}
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ $money($item->price) }}</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ $quantity($item->quantity) }} {{ $item->measure }}</td>
                                <td class="px-5 py-3 text-right font-medium text-slate-900">{{ $money($item->sum) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <dl class="space-y-1 border-t border-slate-200 px-5 py-4 text-sm">
                    @if ((float) $order->discount > 0)
                        <div class="flex justify-between text-slate-600"><dt>Скидка</dt><dd>−{{ $money($order->discount) }}</dd></div>
                    @endif

                    @if ($order->delivery_name)
                        <div class="flex justify-between text-slate-600"><dt>Доставка: {{ $order->delivery_name }}</dt><dd>{{ $money($order->delivery_price) }}</dd></div>
                    @endif

                    <div class="flex justify-between pt-1 text-base font-semibold text-slate-900"><dt>Итого</dt><dd>{{ $money($order->total) }}</dd></div>
                </dl>
            </div>

            @if ($order->delivery_track)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                    Трек-номер: <span class="font-mono font-medium text-slate-900">{{ $order->delivery_track }}</span>
                    @if ($order->delivery_status) — {{ $order->delivery_status }} @endif

                    @if ($trackUrl = $order->deliveryTrackUrl())
                        <a href="{{ $trackUrl }}" target="_blank" rel="noopener" class="ml-2 font-medium text-brand-600 hover:underline">Отследить</a>
                    @endif
                </div>
            @endif

            <a href="{{ route('account.orders') }}" class="inline-block text-sm font-medium text-brand-600 hover:underline">← Все заказы</a>
        </div>
    </x-nexor-account::cabinet>
@endsection
