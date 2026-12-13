<?php

use Illuminate\Routing\PendingResourceRegistration;
use Illuminate\Support\Facades\Route;
use Nexor\Cms\Http\Controllers\Api\ActivityLogController;
use Nexor\Cms\Http\Controllers\Api\AgreementController;
use Nexor\Cms\Http\Controllers\Api\BackupController;
use Nexor\Cms\Http\Controllers\Api\BootstrapController;
use Nexor\Cms\Http\Controllers\Api\CacheController;
use Nexor\Cms\Http\Controllers\Api\CookieController;
use Nexor\Cms\Http\Controllers\Api\DashboardController;
use Nexor\Cms\Http\Controllers\Api\FeedbackFormController;
use Nexor\Cms\Http\Controllers\Api\FeedbackSubmissionController;
use Nexor\Cms\Http\Controllers\Api\IblockController;
use Nexor\Cms\Http\Controllers\Api\IblockElementController;
use Nexor\Cms\Http\Controllers\Api\IblockPropertyController;
use Nexor\Cms\Http\Controllers\Api\IblockSectionController;
use Nexor\Cms\Http\Controllers\Api\IblockTypeController;
use Nexor\Cms\Http\Controllers\Api\MailTemplateController;
use Nexor\Cms\Http\Controllers\Api\MenuController;
use Nexor\Cms\Http\Controllers\Api\MenuItemController;
use Nexor\Cms\Http\Controllers\Api\ModuleController;
use Nexor\Cms\Http\Controllers\Api\ProfileController;
use Nexor\Cms\Http\Controllers\Api\RestoreController;
use Nexor\Cms\Http\Controllers\Api\RoleController;
use Nexor\Cms\Http\Controllers\Api\SettingController;
use Nexor\Cms\Http\Controllers\Api\ToolsController;
use Nexor\Cms\Http\Controllers\Api\UpdateController;
use Nexor\Cms\Http\Controllers\Api\UserController;
use Nexor\Cms\Http\Controllers\Api\UserFieldController;

/**
 * JSON API behind the Vue panel. Session-authenticated like the rest of the
 * admin, so the SPA needs no tokens — only the CSRF cookie.
 */
$guard = function (PendingResourceRegistration $resource, string $middleware, string $prefix): PendingResourceRegistration {
    return $resource
        ->middlewareFor(['index', 'show'], "{$middleware}:{$prefix}view")
        ->middlewareFor('store', "{$middleware}:{$prefix}create")
        ->middlewareFor('update', "{$middleware}:{$prefix}update")
        ->middlewareFor('destroy', "{$middleware}:{$prefix}delete");
};

Route::get('bootstrap', BootstrapController::class)->name('bootstrap');

// Свой профиль доступен каждому, кто вошёл в панель, — отдельного права нет.
Route::controller(ProfileController::class)->prefix('profile')->name('profile.')->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::put('/', 'update')->name('update');
    Route::put('password', 'password')->name('password');
});
Route::get('dashboard', DashboardController::class)->name('dashboard');

Route::get('modules', [ModuleController::class, 'index'])
    ->name('modules.index')
    ->middleware('nexor.permission:modules.view');

Route::put('modules/{code}', [ModuleController::class, 'update'])
    ->name('modules.update')
    ->middleware('nexor.permission:modules.update');

// Свои поля пользователей: набор — отдельным правом, сама схема нужна карточке.
Route::get('users/schema', [UserController::class, 'schema'])
    ->name('users.schema')
    ->middleware('nexor.permission:users.view');

Route::get('user-field-types', [UserFieldController::class, 'types'])
    ->name('user-fields.types')
    ->middleware('nexor.permission:user_fields.manage');

Route::apiResource('user-fields', UserFieldController::class)
    ->parameters(['user-fields' => 'field'])
    ->middleware('nexor.permission:user_fields.manage');

$guard(Route::apiResource('users', UserController::class), 'nexor.permission', 'users.');
$guard(Route::apiResource('roles', RoleController::class), 'nexor.permission', 'roles.');

$guard(
    Route::apiResource('iblock-types', IblockTypeController::class)->parameters(['iblock-types' => 'iblockType']),
    'nexor.permission',
    'iblock_types.',
);

$guard(Route::apiResource('iblocks', IblockController::class), 'nexor.permission', 'iblocks.');

Route::prefix('iblocks/{iblock}')->name('iblocks.')->group(function () use ($guard): void {
    Route::apiResource('properties', IblockPropertyController::class)
        ->parameters(['properties' => 'property'])
        ->middleware('nexor.permission:iblocks.update');

    $guard(
        Route::apiResource('sections', IblockSectionController::class)->parameters(['sections' => 'section']),
        'nexor.iblock',
        '',
    );

    $guard(
        Route::apiResource('elements', IblockElementController::class)->parameters(['elements' => 'element']),
        'nexor.iblock',
        '',
    );

    // Свойства разделов — из них собирается вкладка формы раздела.
    Route::get('section-schema', [IblockSectionController::class, 'schema'])
        ->name('sections.schema')
        ->middleware('nexor.iblock:view');

    // Field definitions the element form is built from.
    Route::get('schema', [IblockElementController::class, 'schema'])
        ->name('schema')
        ->middleware('nexor.iblock:view');

    // Торговые предложения товара, для вкладки «Предложения».
    Route::get('elements/{element}/offers', [IblockElementController::class, 'offers'])
        ->name('elements.offers')
        ->middleware('nexor.iblock:view');

    // Привязка уже существующих предложений к товару.
    Route::post('elements/{element}/offers', [IblockElementController::class, 'attachOffers'])
        ->name('elements.offers.attach')
        ->middleware('nexor.iblock:update');

    // Tabs of the element form, editable per infoblock.
    Route::put('form-layout', [IblockElementController::class, 'saveLayout'])
        ->name('form-layout.update')
        ->middleware('nexor.permission:iblocks.update');
});

$guard(Route::apiResource('menus', MenuController::class), 'nexor.permission', 'menus.');

Route::get('menu-meta', [MenuController::class, 'meta'])
    ->name('menus.meta')
    ->middleware('nexor.permission:menus.view');

Route::middleware('nexor.permission:menus.update')->group(function (): void {
    Route::post('menus/{menu}/items', [MenuItemController::class, 'store'])->name('menus.items.store');
    Route::put('menus/{menu}/items/{item}', [MenuItemController::class, 'update'])->name('menus.items.update');
    Route::delete('menus/{menu}/items/{item}', [MenuItemController::class, 'destroy'])->name('menus.items.destroy');
    Route::put('menus/{menu}/reorder', [MenuItemController::class, 'reorder'])->name('menus.items.reorder');
});

Route::get('settings', [SettingController::class, 'index'])
    ->name('settings.index')
    ->middleware('nexor.permission:settings.view');

Route::middleware('nexor.permission:settings.update')->group(function (): void {
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

    // Definitions themselves, so a site can grow its own fields.
    Route::post('settings/definitions', [SettingController::class, 'store'])->name('settings.definitions.store');
    Route::put('settings/definitions/{setting}', [SettingController::class, 'updateDefinition'])
        ->name('settings.definitions.update');
    Route::delete('settings/definitions/{setting}', [SettingController::class, 'destroy'])
        ->name('settings.definitions.destroy');
});

Route::apiResource('mail-templates', MailTemplateController::class)
    ->parameters(['mail-templates' => 'template'])
    ->middlewareFor(['index', 'show'], 'nexor.permission:mail.view')
    ->middlewareFor(['store', 'update', 'destroy'], 'nexor.permission:mail.update');

Route::post('mail-templates/{template}/send', [MailTemplateController::class, 'send'])
    ->name('mail-templates.send')
    ->middleware('nexor.permission:mail.update');

/*
 * Формы обратной связи и соглашения к ним.
 */
Route::get('form-meta', [FeedbackFormController::class, 'meta'])
    ->name('forms.meta')
    ->middleware('nexor.permission:forms.view');

// Право (создание или изменение формы) проверяет сам контроллер.
Route::post('forms/telegram-test', [FeedbackFormController::class, 'testTelegram'])
    ->name('forms.telegram-test')
    ->middleware(['nexor.permission:forms.view', 'throttle:10,1']);

$guard(Route::apiResource('forms', FeedbackFormController::class), 'nexor.permission', 'forms.');

Route::prefix('forms/{form}/submissions')->name('forms.submissions.')->scopeBindings()->group(function (): void {
    Route::middleware('nexor.permission:forms.submissions.view')->group(function (): void {
        Route::get('/', [FeedbackSubmissionController::class, 'index'])->name('index');
        Route::get('{submission}', [FeedbackSubmissionController::class, 'show'])->name('show');
        Route::get('{submission}/files/{field}', [FeedbackSubmissionController::class, 'file'])
            ->where('field', '[a-z][a-z0-9_]*')
            ->name('file');
    });

    Route::delete('{submission}', [FeedbackSubmissionController::class, 'destroy'])
        ->name('destroy')
        ->middleware('nexor.permission:forms.submissions.delete');
});

$guard(Route::apiResource('agreements', AgreementController::class), 'nexor.permission', 'agreements.');

/*
 * Cookie: настройки баннера, счётчики и журнал согласий.
 *
 * Счётчик — это код, который попадёт на все страницы сайта, поэтому правка
 * закрыта отдельным правом, а не общим «редактировать настройки».
 */
Route::prefix('cookies')->name('cookies.')->group(function (): void {
    Route::get('/', [CookieController::class, 'show'])
        ->name('show')->middleware('nexor.permission:cookies.view');
    Route::put('/', [CookieController::class, 'update'])
        ->name('update')->middleware('nexor.permission:cookies.update');

    Route::post('counters', [CookieController::class, 'storeCounter'])
        ->name('counters.store')->middleware('nexor.permission:cookies.update');
    Route::put('counters/{counter}', [CookieController::class, 'updateCounter'])
        ->name('counters.update')->middleware('nexor.permission:cookies.update');
    Route::delete('counters/{counter}', [CookieController::class, 'destroyCounter'])
        ->name('counters.destroy')->middleware('nexor.permission:cookies.update');

    Route::get('consents', [CookieController::class, 'consents'])
        ->name('consents')->middleware('nexor.permission:cookies.consents.view');
    Route::delete('consents', [CookieController::class, 'prune'])
        ->name('consents.prune')->middleware('nexor.permission:cookies.update');
});

/*
 * Developer console. Authorisation is enforced inside the controller — super
 * administrator plus a config switch — because it must never become a
 * permission that the roles screen can hand out.
 */
Route::prefix('tools')->name('tools.')->group(function (): void {
    Route::get('/', [ToolsController::class, 'state'])->name('state');
    Route::post('sql', [ToolsController::class, 'sql'])->name('sql');
    Route::post('php', [ToolsController::class, 'php'])->name('php');
});

/*
 * Кеширование: сборка кеша Laravel пишет в bootstrap/cache — право отдельное.
 */
Route::middleware('nexor.permission:cache.manage')->name('cache.')->prefix('cache')->group(function (): void {
    Route::get('/', [CacheController::class, 'index'])->name('index');
    Route::post('laravel', [CacheController::class, 'laravel'])->name('laravel');
    Route::post('clear', [CacheController::class, 'clear'])->name('clear');
    Route::post('prune', [CacheController::class, 'prune'])->name('prune');
    Route::put('settings', [CacheController::class, 'settings'])->name('settings');
});

/*
 * Резервные копии: в архиве весь сайт вместе с .env и базой — право отдельное.
 */
Route::middleware('nexor.permission:backups.manage')->name('backups.')->prefix('backups')->group(function (): void {
    Route::get('/', [BackupController::class, 'index'])->name('index');
    Route::post('/', [BackupController::class, 'store'])->name('store');
    Route::post('{backup}/step', [BackupController::class, 'step'])->name('step');
    Route::get('{backup}/download/{part}', [BackupController::class, 'download'])->name('download')->whereNumber('part');
    Route::delete('{backup}', [BackupController::class, 'destroy'])->name('destroy');
});

/*
 * Восстановление: заменяет файлы и базу сайта — право отдельное от копий.
 * Шаги идут не сюда, а на admin.restore.step — по токену, без сессии.
 */
Route::middleware('nexor.permission:backups.restore')->group(function (): void {
    Route::get('restore', [RestoreController::class, 'show'])->name('restore.show');
    Route::post('restore', [RestoreController::class, 'store'])->name('restore.store');
    Route::post('restore/resume', [RestoreController::class, 'resume'])->name('restore.resume');
    Route::delete('restore', [RestoreController::class, 'destroy'])->name('restore.destroy');

    // Архив с компьютера: тома приходят кусками — так проходит лимит хостинга на загрузку.
    Route::post('backups/uploads', [RestoreController::class, 'upload'])->name('backups.uploads.store');
    Route::post('backups/uploads/{backup}/chunk', [RestoreController::class, 'chunk'])->name('backups.uploads.chunk');
});

/*
 * Обновления и установка модулей: composer запускается на сервере, поэтому
 * право отдельное, а список пакетов — закрытый.
 */
Route::middleware('nexor.permission:updates.manage')->name('updates.')->prefix('updates')->group(function (): void {
    Route::get('/', [UpdateController::class, 'index'])->name('index');
    Route::post('update', [UpdateController::class, 'update'])->name('update');
    Route::post('install', [UpdateController::class, 'install'])->name('install');
    Route::get('status/{id?}', [UpdateController::class, 'status'])->name('status');
});

Route::get('logs', ActivityLogController::class)
    ->name('logs.index')
    ->middleware('nexor.permission:logs.view');
