<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\AccountLinks;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\LoginIdentifier;
use Nexor\Cms\Support\ActivityLogger;

/**
 * Вход и выход на сайте.
 */
class AuthController extends Controller
{
    /** После стольких неудач подряд вход закрывается на время. */
    public const MAX_ATTEMPTS = 10;

    public const LOCK_SECONDS = 900;

    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('account.index');
        }

        return view('nexor-account::pages.login', [
            'loginLabel' => Account::loginLabel(),
            'registrationOpen' => Account::registrationOpen(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], [], ['login' => mb_strtolower(Account::loginLabel()), 'password' => 'пароль']);

        $key = 'account-login:'.sha1(Str::lower(trim($credentials['login'])).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return back()->onlyInput('login')->withErrors([
                'login' => 'Слишком много неудачных попыток. Попробуйте через '.$minutes.' мин. или восстановите пароль.',
            ]);
        }

        $user = LoginIdentifier::find($credentials['login'], Account::loginFields());

        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->getAuthPassword())) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            return back()->onlyInput('login')->withErrors([
                'login' => $user && ! $user->is_active ? 'Учётная запись заблокирована.' : 'Неверный '.mb_strtolower(Account::loginLabel()).' или пароль.',
            ]);
        }

        RateLimiter::clear($key);

        if (Account::verifiesEmail() && $user->email_verified_at === null) {
            AccountMailer::send($user, AccountMailer::VERIFY, ['link' => AccountLinks::verify($user)]);

            return back()->onlyInput('login')->withErrors([
                'login' => 'Сначала подтвердите e-mail: мы отправили письмо со ссылкой ещё раз.',
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        ActivityLogger::log('login', $user, 'Вход в личный кабинет');

        return redirect()->intended(route('account.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
