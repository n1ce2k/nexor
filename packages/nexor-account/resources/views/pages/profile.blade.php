{{--
    Кабинет: профиль, аватар, e-mail, пароль, удаление аккаунта.

    Приходит: $user, $avatarUrl, $initials, $showLogin, $sections.
--}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Личный кабинет')

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Личный кабинет');
    }

    $card = 'rounded-2xl border border-slate-200 bg-white p-6 shadow-sm';
    $button = 'rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700';
@endphp

@section('content')
    <x-nexor-account::cabinet title="Личный кабинет" :sections="$sections">
        <div class="space-y-6">
            {{-- Профиль --}}
            <form method="POST" action="{{ route('account.profile.update') }}" enctype="multipart/form-data" class="{{ $card }}">
                @csrf
                @method('PUT')

                <h2 class="mb-5 text-lg font-semibold text-slate-900">Профиль</h2>

                <div class="mb-6 flex items-center gap-4">
                    @if ($avatarUrl)
                        <img src="{{ $avatarUrl }}" alt="" class="size-16 rounded-full object-cover">
                    @else
                        <span class="flex size-16 items-center justify-center rounded-full bg-brand-100 text-lg font-semibold text-brand-700">{{ $initials }}</span>
                    @endif

                    <div class="space-y-1 text-sm">
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50">
                            Загрузить фото
                            <input type="file" name="avatar" accept="image/*" class="sr-only">
                        </label>

                        @if ($avatarUrl)
                            <label class="flex cursor-pointer items-center gap-2 text-slate-500">
                                <input type="checkbox" name="avatar_remove" value="1" class="size-4 rounded border-slate-300">
                                убрать фото
                            </label>
                        @endif

                        @error('avatar')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    @include('nexor-account::partials.field', [
                        'name' => 'name', 'label' => 'Имя', 'required' => true,
                        'value' => old('name', $user->name), 'autocomplete' => 'name',
                    ])

                    @include('nexor-account::partials.field', [
                        'name' => 'phone', 'label' => 'Телефон', 'type' => 'tel',
                        'value' => old('phone', $user->phone), 'autocomplete' => 'tel',
                    ])

                    @if ($showLogin)
                        @include('nexor-account::partials.field', [
                            'name' => 'login', 'label' => 'Логин',
                            'value' => old('login', $user->login), 'autocomplete' => 'username',
                            'hint' => 'Латиница, цифры, точка, дефис и подчёркивание.',
                        ])
                    @endif
                </div>

                <div class="mt-6">
                    <button type="submit" class="{{ $button }}">Сохранить</button>
                </div>
            </form>

            {{-- E-mail --}}
            <form method="POST" action="{{ route('account.profile.email') }}" class="{{ $card }}">
                @csrf

                <h2 class="mb-1 text-lg font-semibold text-slate-900">E-mail</h2>
                <p class="mb-5 text-sm text-slate-600">
                    Сейчас: <span class="font-medium text-slate-900">{{ $user->email }}</span>.
                    Новый адрес начнёт работать после перехода по ссылке из письма на него.
                </p>

                <div class="grid gap-5 sm:grid-cols-2">
                    @include('nexor-account::partials.field', [
                        'name' => 'email', 'label' => 'Новый e-mail', 'type' => 'email', 'required' => true,
                        'bag' => 'email', 'value' => '', 'autocomplete' => 'email',
                    ])

                    @include('nexor-account::partials.field', [
                        'name' => 'current_password', 'label' => 'Пароль', 'type' => 'password', 'required' => true,
                        'bag' => 'email', 'autocomplete' => 'current-password',
                    ])
                </div>

                <div class="mt-6">
                    <button type="submit" class="{{ $button }}">Сменить e-mail</button>
                </div>
            </form>

            {{-- Пароль --}}
            <form method="POST" action="{{ route('account.profile.password') }}" class="{{ $card }}">
                @csrf
                @method('PUT')

                <h2 class="mb-5 text-lg font-semibold text-slate-900">Пароль</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        @include('nexor-account::partials.field', [
                            'name' => 'current_password', 'label' => 'Текущий пароль', 'type' => 'password', 'required' => true,
                            'bag' => 'password', 'autocomplete' => 'current-password',
                        ])
                    </div>

                    @include('nexor-account::partials.field', [
                        'name' => 'password', 'label' => 'Новый пароль', 'type' => 'password', 'required' => true,
                        'bag' => 'password', 'autocomplete' => 'new-password', 'hint' => 'Не короче 8 символов.',
                    ])

                    @include('nexor-account::partials.field', [
                        'name' => 'password_confirmation', 'label' => 'Повторите пароль', 'type' => 'password', 'required' => true,
                        'bag' => 'password', 'autocomplete' => 'new-password',
                    ])
                </div>

                <div class="mt-6">
                    <button type="submit" class="{{ $button }}">Сменить пароль</button>
                </div>
            </form>

            {{-- Удаление --}}
            <details class="{{ $card }} border-red-200" @if ($errors->delete->any()) open @endif>
                <summary class="cursor-pointer text-lg font-semibold text-red-700">Удалить аккаунт</summary>

                <form method="POST" action="{{ route('account.profile.destroy') }}" class="mt-4 space-y-4">
                    @csrf
                    @method('DELETE')

                    <p class="text-sm text-slate-600">
                        Имя, e-mail, телефон и фото будут удалены, войти в аккаунт станет нельзя. Заказы останутся
                        у магазина — их положено хранить, — но больше не будут связаны с вами. Отменить удаление нельзя.
                    </p>

                    <div class="max-w-sm">
                        @include('nexor-account::partials.field', [
                            'name' => 'current_password', 'label' => 'Пароль', 'type' => 'password', 'required' => true,
                            'bag' => 'delete', 'autocomplete' => 'current-password',
                        ])
                    </div>

                    <button type="submit" class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700">
                        Удалить аккаунт навсегда
                    </button>
                </form>
            </details>
        </div>
    </x-nexor-account::cabinet>
@endsection
