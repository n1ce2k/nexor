<?php

namespace Nexor\Account\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\Accounts;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Мои заказы» есть, только когда включены магазин и сам раздел.
 */
class OrdersSection
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Accounts::shopInstalled() && Account::section('orders'), 404);

        return $next($request);
    }
}
