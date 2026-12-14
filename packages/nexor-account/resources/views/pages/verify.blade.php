{{-- «Проверьте почту» — после регистрации с подтверждением e-mail. --}}

@extends(config('nexor-account.layout', 'site.layout'))

@section('title', 'Подтвердите e-mail')

@section('content')
    <x-nexor-account::auth-card title="Подтвердите e-mail">
        <div class="space-y-5 text-sm text-slate-700">
            <p>
                Мы отправили письмо со ссылкой@if ($email) на <span class="font-medium text-slate-900">{{ $email }}</span>@endif.
                Перейдите по ней — и аккаунт заработает. Письмо может попасть в «Спам».
            </p>

            <form method="POST" action="{{ route('account.verify.resend') }}" class="space-y-3">
                @csrf

                @include('nexor-account::partials.field', [
                    'name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true,
                    'value' => old('email', $email), 'autocomplete' => 'email',
                ])

                <button type="submit"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                    Отправить письмо ещё раз
                </button>
            </form>
        </div>

        <x-slot:footer>
            <a href="{{ route('account.login') }}" class="font-medium text-brand-600 hover:underline">Ко входу</a>
        </x-slot:footer>
    </x-nexor-account::auth-card>
@endsection
