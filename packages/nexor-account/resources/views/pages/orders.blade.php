{{-- «Мои заказы». Приходит: $orders (страница списка), $sections. --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Мои заказы')

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Личный кабинет', route('account.index'));
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Мои заказы');
    }

    $tones = ['blue' => 'bg-blue-50 text-blue-700', 'amber' => 'bg-amber-50 text-amber-700', 'green' => 'bg-emerald-50 text-emerald-700', 'gray' => 'bg-slate-100 text-slate-600'];
@endphp

@section('content')
    <x-nexor-account::cabinet title="Мои заказы" :sections="$sections">
        @if ($orders->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-600">
                Заказов пока нет.
            </div>
        @else
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <ul class="divide-y divide-slate-200">
                    @foreach ($orders as $order)
                        <li>
                            <a href="{{ route('account.orders.show', $order->id) }}"
                               class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 transition hover:bg-slate-50">
                                <span class="font-semibold text-slate-900">№{{ $order->number }}</span>
                                <span class="text-sm text-slate-500">{{ $order->created_at?->format('d.m.Y') }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tones[$order->status->color()] ?? $tones['gray'] }}">
                                    {{ $order->status->label() }}
                                </span>
                                <span class="text-sm text-slate-500">{{ $order->payment_status?->label() }}</span>
                                <span class="ml-auto font-semibold text-slate-900">
                                    {{ \Nexor\Shop\Support\Shop::format((float) $order->total) }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="mt-6">{{ $orders->links() }}</div>
        @endif
    </x-nexor-account::cabinet>
@endsection
