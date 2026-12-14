{{-- Новый пароль по ссылке из письма. Форма уходит на тот же подписанный адрес. --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Новый пароль')

@section('content')
    <x-nexor-account::auth-card title="Новый пароль">
        <form method="POST" action="{{ $action }}" class="space-y-5">
            @csrf

            <p class="text-sm text-slate-600">Аккаунт: <span class="font-medium text-slate-900">{{ $email }}</span></p>

            {{-- Менеджеру паролей — чтобы он сохранил пароль к нужному логину. --}}
            <input type="email" name="username" value="{{ $email }}" autocomplete="username" class="hidden" readonly>

            @include('nexor-account::partials.field', [
                'name' => 'password', 'label' => 'Новый пароль', 'type' => 'password', 'required' => true,
                'autocomplete' => 'new-password', 'hint' => 'Не короче 8 символов.', 'attrs' => 'autofocus',
            ])

            @include('nexor-account::partials.field', [
                'name' => 'password_confirmation', 'label' => 'Повторите пароль', 'type' => 'password', 'required' => true,
                'autocomplete' => 'new-password',
            ])

            <button type="submit"
                    class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                Сохранить пароль
            </button>
        </form>
    </x-nexor-account::auth-card>
@endsection
