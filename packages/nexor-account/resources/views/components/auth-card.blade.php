{{--
    Обёртка страниц входа, регистрации и восстановления: узкая карточка по центру.

    <x-nexor-account::auth-card title="Вход"> … <x-slot:footer>…</x-slot:footer> </x-nexor-account::auth-card>
--}}

@props(['title'])

<div class="mx-auto max-w-md px-4 py-14 sm:px-6">
    <h1 class="mb-6 text-center text-3xl font-semibold tracking-tight text-slate-900">{{ $title }}</h1>

    @include('nexor-account::partials.status')

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="mt-6 text-center text-sm text-slate-600">{{ $footer }}</div>
    @endisset
</div>
