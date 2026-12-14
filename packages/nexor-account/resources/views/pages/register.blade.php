{{--
    Регистрация. Какие поля показывать и какие обязательны — настройки
    кабинета, вкладка «Поля». Поля пользователей рисует ядро тем же кодом,
    что и в формах обратной связи.
--}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Регистрация')

@php
    if (class_exists(\Nexor\Cms\Support\CurrentPage::class)) {
        \Nexor\Cms\Support\CurrentPage::get()->crumb('Регистрация');
    }

    $types = ['email' => 'email', 'phone' => 'tel'];
    $autocomplete = ['name' => 'name', 'email' => 'email', 'phone' => 'tel', 'login' => 'username'];
@endphp

@section('content')
    <x-nexor-account::auth-card title="Регистрация">
        <form method="POST" action="{{ route('account.register.store') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf

            @foreach ($fields as $field)
                @include('nexor-account::partials.field', [
                    'name' => $field['code'],
                    'label' => $field['label'],
                    'type' => $types[$field['code']] ?? 'text',
                    'required' => $field['required'],
                    'autocomplete' => $autocomplete[$field['code']] ?? null,
                    'hint' => $field['code'] === 'login' ? 'Латиница, цифры, точка, дефис и подчёркивание.' : null,
                ])
            @endforeach

            @foreach ($userFields as $userField)
                @php($required = in_array($userField->code, $requiredUserFields, true))
                @php($name = 'fields['.$userField->code.']')
                @php($message = $errors->first('fields.'.$userField->code))

                <div>
                    <label for="account-field-{{ $userField->code }}" class="mb-1.5 block text-sm font-medium text-slate-900">
                        {{ $userField->name }} @if ($required)<span class="text-red-500">*</span>@endif
                    </label>

                    @if ($userField->type->value === 'select')
                        <select id="account-field-{{ $userField->code }}" name="{{ $name }}" @if ($required) required @endif
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 focus:outline-none">
                            <option value="">—</option>
                            @foreach ($userField->options() as $option)
                                <option value="{{ $option['value'] }}" @selected(old('fields.'.$userField->code) === $option['value'])>{{ $option['value'] }}</option>
                            @endforeach
                        </select>
                    @elseif ($userField->type->value === 'boolean')
                        <input type="hidden" name="{{ $name }}" value="0">
                        <input id="account-field-{{ $userField->code }}" type="checkbox" name="{{ $name }}" value="1" @checked(old('fields.'.$userField->code))
                               class="size-4 rounded border-slate-300 text-brand-600">
                    @elseif (in_array($userField->type->value, ['text', 'html'], true))
                        <textarea id="account-field-{{ $userField->code }}" name="{{ $name }}" rows="3" @if ($required) required @endif
                                  class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 focus:outline-none">{{ old('fields.'.$userField->code) }}</textarea>
                    @else
                        <input id="account-field-{{ $userField->code }}" name="{{ $name }}" value="{{ old('fields.'.$userField->code) }}"
                               type="{{ match ($userField->type->value) { 'integer', 'decimal' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'color' => 'color', default => 'text' } }}"
                               @if ($required) required @endif
                               class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 focus:outline-none">
                    @endif

                    @if ($message)
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @endif
                </div>
            @endforeach

            @include('nexor-account::partials.field', [
                'name' => 'password', 'label' => 'Пароль', 'type' => 'password', 'required' => true,
                'autocomplete' => 'new-password', 'hint' => 'Не короче 8 символов.',
            ])

            @include('nexor-account::partials.field', [
                'name' => 'password_confirmation', 'label' => 'Повторите пароль', 'type' => 'password', 'required' => true,
                'autocomplete' => 'new-password',
            ])

            @if ($captcha)
                @include('nexor::components.form.partials.captcha', ['captcha' => $captcha, 'idPrefix' => 'account-register', 'wire' => false])
            @endif

            @if ($agreement)
                @include('nexor::components.form.partials.agreement', ['agreement' => $agreement, 'wire' => false])
            @endif

            <button type="submit"
                    class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                Зарегистрироваться
            </button>
        </form>

        <x-slot:footer>
            Уже есть аккаунт? <a href="{{ route('account.login') }}" class="font-medium text-brand-600 hover:underline">Войти</a>
        </x-slot:footer>
    </x-nexor-account::auth-card>
@endsection
