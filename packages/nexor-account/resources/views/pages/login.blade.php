{{-- Вход на сайте. Макет — config('nexor-account.layout'). --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Вход')

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Вход');
    }
@endphp

@section('content')
    <x-nexor-account::auth-card title="Вход">
        <form method="POST" action="{{ route('account.login.store') }}" class="space-y-5">
            @csrf

            @include('nexor-account::partials.field', [
                'name' => 'login', 'label' => $loginLabel, 'required' => true,
                'autocomplete' => 'username', 'attrs' => 'autofocus',
            ])

            @include('nexor-account::partials.field', [
                'name' => 'password', 'label' => 'Пароль', 'type' => 'password', 'required' => true,
                'autocomplete' => 'current-password',
            ])

            <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                <label class="flex cursor-pointer items-center gap-2 text-slate-700">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember'))
                           class="size-4 rounded border-slate-300 text-brand-600 focus:ring-2 focus:ring-brand-500/40">
                    Запомнить меня
                </label>

                <a href="{{ route('account.password.forgot') }}" class="font-medium text-brand-600 hover:underline">Забыли пароль?</a>
            </div>

            <button type="submit"
                    class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                Войти
            </button>
        </form>

        @if ($registrationOpen)
            <x-slot:footer>
                Нет аккаунта? <a href="{{ route('account.register') }}" class="font-medium text-brand-600 hover:underline">Зарегистрироваться</a>
            </x-slot:footer>
        @endif
    </x-nexor-account::auth-card>
@endsection
