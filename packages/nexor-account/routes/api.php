<?php

use Illuminate\Support\Facades\Route;
use Nexor\Account\Http\Controllers\Api\SettingsController;

/**
 * API кабинета для панели. Префикс `/admin/api`, группа уже под `nexor.feature:account`.
 */
Route::prefix('account')->name('account.')->group(function (): void {
    Route::get('settings', [SettingsController::class, 'show'])
        ->name('settings.show')->middleware('nexor.permission:account.settings.view');
    Route::put('settings', [SettingsController::class, 'update'])
        ->name('settings.update')->middleware('nexor.permission:account.settings.update');
});
