{{-- «Забыли пароль?» — ссылка на новый пароль приходит на e-mail. --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Восстановление пароля')

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Восстановление пароля');
    }
@endphp

@section('content')
    <x-nexor-account::auth-card title="Восстановление пароля">
        <form method="POST" action="{{ route('account.password.send') }}" class="space-y-5">
            @csrf

            <p class="text-sm text-slate-600">Укажите e-mail аккаунта — пришлём ссылку, по которой можно задать новый пароль.</p>

            @include('nexor-account::partials.field', [
                'name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true,
                'autocomplete' => 'email', 'attrs' => 'autofocus',
            ])

            @if ($captcha)
                @include('nexor::components.form.partials.captcha', ['captcha' => $captcha, 'idPrefix' => 'account-forgot', 'wire' => false])
            @endif

            <button type="submit"
                    class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                Прислать ссылку
            </button>
        </form>

        <x-slot:footer>
            Вспомнили? <a href="{{ route('account.login') }}" class="font-medium text-brand-600 hover:underline">Войти</a>
        </x-slot:footer>
    </x-nexor-account::auth-card>
@endsection
