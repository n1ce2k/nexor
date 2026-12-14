<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Nexor\Account\Support\AccountCaptcha;
use Nexor\Account\Support\AccountLinks;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\Accounts;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\FormCaptcha;
use Nexor\Cms\Support\Nexor;

/**
 * «Забыли пароль?» и «задать пароль» по ссылке из письма.
 */
class PasswordController extends Controller
{
    public function forgot(): View
    {
        return view('nexor-account::pages.forgot', ['captcha' => AccountCaptcha::viewData()]);
    }

    public function send(Request $request): RedirectResponse
    {
        $email = (string) $request->validate(['email' => ['required', 'email', 'max:255']], [], ['email' => 'e-mail'])['email'];

        if ($error = AccountCaptcha::verify([
            'token' => $request->input('captcha_token'),
            'id' => $request->input('captcha_id'),
            'answer' => $request->input('captcha_answer'),
        ], $request->ip())) {
            throw ValidationException::withMessages([FormCaptcha::ERROR_KEY => $error]);
        }

        $key = 'account-password:'.sha1(mb_strtolower($email));

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 600);

            $account = Nexor::userModel()::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

            if ($account && $account->is_active) {
                AccountMailer::send($account, AccountMailer::PASSWORD, ['link' => AccountLinks::password($account)]);
            }
        }

        // Ответ одинаковый: по нему нельзя узнать, есть ли такой аккаунт.
        return back()->with('account.status', 'Если такой адрес зарегистрирован — письмо со ссылкой уже в пути.');
    }

    /**
     * Форма нового пароля по ссылке из письма.
     */
    public function edit(Request $request, int $id, string $hash): View|RedirectResponse
    {
        $account = $this->account($id, $hash);

        if (! $account) {
            return redirect()->route('account.password.forgot')->withErrors(['email' => 'Ссылка устарела или уже использована — запросите новую.']);
        }

        return view('nexor-account::pages.reset', ['email' => $account->email, 'action' => $request->fullUrl()]);
    }

    public function update(Request $request, int $id, string $hash): RedirectResponse
    {
        $account = $this->account($id, $hash);

        if (! $account) {
            return redirect()->route('account.password.forgot')->withErrors(['email' => 'Ссылка устарела или уже использована — запросите новую.']);
        }

        $password = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]], [], ['password' => 'пароль'])['password'];

        $account->forceFill(['password' => $password])->save();

        // Письмо дошло — значит, адрес настоящий.
        Accounts::verified($account);
        ActivityLogger::log('updated', $account, 'Пароль задан по ссылке из письма');

        Auth::login($account);
        $request->session()->regenerate();

        return redirect()->route('account.index')->with('account.status', 'Пароль сохранён.');
    }

    protected function account(int $id, string $hash): mixed
    {
        $account = Nexor::userModel()::query()->find($id);

        return $account && $account->is_active && AccountLinks::matchesPassword($account, $hash) ? $account : null;
    }
}
