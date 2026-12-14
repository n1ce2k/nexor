{{-- Сообщение после действия: «Профиль сохранён», «Письмо отправлено». --}}
@if (session('account.status'))
    <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
        {{ session('account.status') }}
    </div>
@endif
