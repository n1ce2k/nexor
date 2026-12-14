<?php

namespace Nexor\Account\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Страницы кабинета — только для вошедших.
 *
 * Не стандартный `auth`: он ведёт на маршрут `login`, которого у сайта нет.
 * Гость попадает на вход кабинета, а после входа — туда, куда шёл.
 */
class Authenticate
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('account.login'));
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('account.login')->withErrors(['login' => 'Учётная запись заблокирована.']);
        }

        return $next($request);
    }
}
