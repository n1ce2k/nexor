<?php

use Illuminate\Support\Facades\Route;
use Nexor\Account\Http\Controllers\Site\AuthController;
use Nexor\Account\Http\Controllers\Site\CabinetController;
use Nexor\Account\Http\Controllers\Site\CaptchaController;
use Nexor\Account\Http\Controllers\Site\OrderController;
use Nexor\Account\Http\Controllers\Site\PasswordController;
use Nexor\Account\Http\Controllers\Site\RegisterController;
use Nexor\Account\Http\Controllers\Site\VerifyController;
use Nexor\Account\Support\Account;

/**
 * Страницы кабинета на сайте. Группа уже под `nexor.feature:account`.
 * Адрес задаётся в панели: «Личный кабинет» → «Общие».
 *
 * Параметр аккаунта — {id}, а не {user}: на {user} ядро вешает поиск модели
 * пользователя, а ссылкам из писем нужен просто номер.
 */
Route::prefix(Account::path())->name('account.')->group(function (): void {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])->name('login.store');
    Route::post('logout', [AuthController::class, 'destroy'])->name('logout');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->name('register.store')->middleware('throttle:20,1');

    Route::get('verify', [VerifyController::class, 'notice'])->name('verify.notice');
    Route::post('verify', [VerifyController::class, 'resend'])->name('verify.resend')->middleware('throttle:10,1');
    Route::get('verify/{id}/{hash}', [VerifyController::class, 'verify'])->name('verify')->middleware('signed')->whereNumber('id');

    Route::get('password', [PasswordController::class, 'forgot'])->name('password.forgot');
    Route::post('password', [PasswordController::class, 'send'])->name('password.send')->middleware('throttle:10,1');
    Route::get('password/{id}/{hash}', [PasswordController::class, 'edit'])->name('password.edit')->middleware('signed')->whereNumber('id');
    Route::post('password/{id}/{hash}', [PasswordController::class, 'update'])->name('password.update')->middleware('signed')->whereNumber('id');

    Route::get('email/{id}/{hash}', [CabinetController::class, 'confirmEmail'])->name('email.confirm')->middleware('signed')->whereNumber('id');

    Route::get('captcha', CaptchaController::class)->name('captcha')->middleware('throttle:30,1');

    Route::middleware('nexor-account.auth')->group(function (): void {
        Route::get('/', [CabinetController::class, 'index'])->name('index');
        Route::put('profile', [CabinetController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [CabinetController::class, 'password'])->name('profile.password');
        Route::post('profile/email', [CabinetController::class, 'email'])->name('profile.email')->middleware('throttle:5,1');
        Route::delete('profile', [CabinetController::class, 'destroy'])->name('profile.destroy');

        Route::get('orders', [OrderController::class, 'index'])->name('orders')->middleware('nexor-account.orders');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show')->middleware('nexor-account.orders')->whereNumber('order');
    });
});
