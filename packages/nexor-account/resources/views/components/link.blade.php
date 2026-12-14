{{--
    «Войти» или «Кабинет» — для шапки сайта: <x-nexor-account::link class="…" />

    Свои подписи: <x-nexor-account::link guest="Вход" user="Мой кабинет" />
    Модуль выключен — ничего не выводится.
--}}

@props(['guest' => 'Войти', 'user' => 'Личный кабинет'])

@if (\Nexor\Cms\Support\Nexor::feature('account') && \Illuminate\Support\Facades\Route::has('account.login'))
    @auth
        <a href="{{ route('account.index') }}" {{ $attributes }}>{{ $user }}</a>
    @else
        <a href="{{ route('account.login') }}" {{ $attributes }}>{{ $guest }}</a>
    @endauth
@endif
