<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Nexor\Account\Support\AccountCaptcha;

/**
 * Новая задача Nexor Captcha по кнопке «другой код» на формах кабинета.
 */
class CaptchaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $id = AccountCaptcha::challenge();

        abort_if($id === null, 404);

        return response()->json([
            'id' => $id,
            'image' => route('nexor.captcha.image', $id),
        ])->header('Cache-Control', 'no-store');
    }
}
