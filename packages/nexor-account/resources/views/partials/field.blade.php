{{--
    Поле формы кабинета.

    Приходит: $name, $label, $type (text), $value, $required, $autocomplete,
    $hint, $bag — набор ошибок (default), $attrs — строка доп. атрибутов.
--}}

@php
    $type ??= 'text';
    $required ??= false;
    $bag ??= 'default';
    $id = 'account-'.str_replace(['[', ']', '.'], '-', $name);
    $message = $errors->getBag($bag)->first($name);
@endphp

<div>
    <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium text-slate-900">
        {{ $label }} @if ($required)<span class="text-red-500">*</span>@endif
    </label>

    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ $value ?? old($name) }}" @endif
           @if ($required) required @endif
           @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
           {!! $attrs ?? '' !!}
           class="w-full rounded-lg border px-3 py-2.5 text-base text-slate-900 focus:ring-2 focus:outline-none {{ $message ? 'border-red-400 focus:border-red-500 focus:ring-red-500/30' : 'border-slate-300 focus:border-brand-500 focus:ring-brand-500/30' }}">

    @if ($message)
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @elseif (! empty($hint))
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
