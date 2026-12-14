<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Nexor\Account\Support\AccountLinks;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\Accounts;
use Nexor\Cms\Support\Nexor;

/**
 * Подтверждение e-mail: страница «проверьте почту», ссылка из письма, повтор.
 */
class VerifyController extends Controller
{
    public function notice(Request $request): View
    {
        return view('nexor-account::pages.verify', [
            'email' => $request->session()->get('account.email'),
        ]);
    }

    /**
     * Ссылка из письма. Подпись проверил middleware `signed`, здесь — что
     * адрес не менялся с момента отправки.
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $account = Nexor::userModel()::query()->find($id);

        if (! $account || ! AccountLinks::matchesEmail($account, $hash)) {
            return redirect()->route('account.login')->withErrors(['login' => 'Ссылка устарела. Войдите — мы пришлём новую.']);
        }

        Accounts::verified($account);

        if ($account->is_active) {
            Auth::login($account);
            $request->session()->regenerate();
        }

        return redirect()->route('account.index')->with('account.status', 'E-mail подтверждён.');
    }

    /**
     * Письмо ещё раз — не чаще раза в минуту и только неподтверждённым.
     */
    public function resend(Request $request): RedirectResponse
    {
        $email = (string) $request->validate(['email' => ['required', 'email']])['email'];
        $key = 'account-verify:'.sha1(mb_strtolower($email));

        if (! RateLimiter::tooManyAttempts($key, 1)) {
            RateLimiter::hit($key, 60);

            $account = Nexor::userModel()::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

            if ($account && $account->email_verified_at === null) {
                AccountMailer::send($account, AccountMailer::VERIFY, ['link' => AccountLinks::verify($account)]);
            }
        }

        // Ответ одинаковый: по нему нельзя узнать, есть ли такой аккаунт.
        return back()->with('account.email', $email)->with('account.status', 'Если такой адрес зарегистрирован и не подтверждён — письмо отправлено.');
    }
}
