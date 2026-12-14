<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\AccountLinks;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\Accounts;
use Nexor\Account\Support\AccountSections;
use Nexor\Account\Support\LoginIdentifier;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\Nexor;
use Nexor\Cms\Support\Uploads;

/**
 * Кабинет: профиль, аватар, пароль, e-mail, удаление аккаунта.
 */
class CabinetController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('nexor-account::pages.profile', [
            'user' => $user,
            'avatarUrl' => $user->avatar ? Uploads::url($user->avatar) : null,
            'initials' => Nexor::initials($user->name),
            'showLogin' => Account::field('login')['show'] || $user->login !== null,
            'sections' => AccountSections::all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[\d\s()\-]{7,}$/', function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                $digits = LoginIdentifier::phoneDigits((string) $value);

                if ($digits !== '' && in_array('phone', Account::loginFields(), true)
                    && DB::table('users')->where('phone_digits', $digits)->where('id', '!=', $user->getKey())->exists()) {
                    $fail('Этот телефон уже указан в другом аккаунте.');
                }
            }],
            'login' => ['nullable', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/', 'not_regex:/^[\d.\-]+$/',
                Rule::unique('users', 'login')->ignore($user->getKey())],
            'avatar' => ['nullable', 'image', 'max:4096'],
            'avatar_remove' => ['boolean'],
        ], [
            'login.not_regex' => 'Логин не может состоять из одних цифр — его спутают с телефоном.',
            'login.regex' => 'Логин — латиница, цифры, точка, дефис и подчёркивание.',
        ], ['name' => 'имя', 'phone' => 'телефон', 'login' => 'логин', 'avatar' => 'аватар']);

        $user->forceFill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'login' => $request->has('login') ? ($data['login'] ?? null) : $user->login,
        ]);
        $user->avatar = Uploads::handle($request, 'avatar', $user->avatar, Nexor::directory('avatars'));
        $user->save();

        ActivityLogger::updated($user, 'Профиль изменён в личном кабинете');

        return back()->with('account.status', 'Профиль сохранён.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['current_password' => 'текущий пароль', 'password' => 'новый пароль']);

        $request->user()->forceFill(['password' => $data['password']])->save();

        ActivityLogger::log('updated', $request->user(), 'Смена пароля в личном кабинете');

        return back()->with('account.status', 'Пароль изменён.');
    }

    /**
     * Новый e-mail вступает в силу только по ссылке из письма на него.
     */
    public function email(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('email', [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'current_password' => ['required', 'current_password'],
        ], [], ['email' => 'новый e-mail', 'current_password' => 'пароль']);

        AccountMailer::send($user, AccountMailer::EMAIL_CHANGE, [
            'link' => AccountLinks::email($user, $data['email']),
            'email' => $data['email'],
        ], $data['email']);

        return back()->with('account.status', 'Ссылка для подтверждения отправлена на '.$data['email'].'.');
    }

    /**
     * Ссылка из письма о новом адресе.
     */
    public function confirmEmail(Request $request, int $id, string $hash): RedirectResponse
    {
        $account = Nexor::userModel()::query()->find($id);
        $email = (string) $request->query('email');

        $taken = Nexor::userModel()::query()->where('email', $email)->where('id', '!=', $id)->exists();

        if (! $account || ! AccountLinks::matchesEmail($account, $hash) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $taken) {
            return redirect()->route('account.index')->withErrors(['email' => 'Ссылка устарела или адрес уже занят.'], 'email');
        }

        $account->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        Accounts::claimGuestOrders($account);

        ActivityLogger::log('updated', $account, 'E-mail изменён в личном кабинете');

        return redirect()->route('account.index')->with('account.status', 'E-mail изменён на '.$email.'.');
    }

    /**
     * Удаление аккаунта — с паролем, чтобы его не удалил тот, кто сел за чужой компьютер.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('delete', [
            'current_password' => ['required', 'current_password'],
        ], [], ['current_password' => 'пароль']);

        $user = $request->user();

        // Администратора из кабинета не удалить: так панель осталась бы без хозяина.
        if ($user->is_super_admin || (method_exists($user, 'hasPermission') && $user->hasPermission('admin.access'))) {
            return back()->withErrors(['current_password' => 'Аккаунт с доступом в панель управления удаляется только в панели.'], 'delete');
        }

        ActivityLogger::log('deleted', $user, 'Аккаунт удалён владельцем из личного кабинета');

        Auth::logout();
        Accounts::delete($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('account.status', 'Аккаунт удалён.');
    }
}
