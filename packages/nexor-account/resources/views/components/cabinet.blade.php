{{--
    Каркас страниц кабинета: меню разделов слева, содержимое справа.

    <x-nexor-account::cabinet title="Профиль" :sections="$sections"> … </x-nexor-account::cabinet>

    Разделы — из AccountSections: модули добавляют свои пункты сами.
--}}

@props(['title', 'sections' => []])

<div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
    <h1 class="mb-8 text-3xl font-semibold tracking-tight text-slate-900">{{ $title }}</h1>

    <div class="grid gap-8 lg:grid-cols-[14rem_1fr]">
        <nav aria-label="Разделы кабинета" class="flex flex-wrap gap-1 lg:flex-col">
            @foreach ($sections as $section)
                <a href="{{ $section['url'] }}" @if ($section['active']) aria-current="page" @endif
                   class="rounded-lg px-3 py-2 text-sm font-medium transition {{ $section['active'] ? 'bg-brand-50 text-brand-700' : 'text-slate-700 hover:bg-slate-100' }}">
                    {{ $section['label'] }}
                </a>
            @endforeach

            <form method="POST" action="{{ route('account.logout') }}" class="lg:mt-2 lg:border-t lg:border-slate-200 lg:pt-2">
                @csrf
                <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">
                    Выйти
                </button>
            </form>
        </nav>

        <div class="min-w-0">
            @include('nexor-account::partials.status')

            {{ $slot }}
        </div>
    </div>
</div>
