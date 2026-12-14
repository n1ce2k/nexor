<?php

namespace Nexor\Account\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\AccountCaptcha;
use Nexor\Account\Support\Accounts;
use Nexor\Cms\Models\Agreement;
use Nexor\Cms\Models\UserField;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\FormCaptcha;
use Nexor\Cms\Support\Nexor;
use Nexor\Cms\Support\Performance\LaravelCache;
use Nexor\Cms\Support\Secrets;
use Throwable;

/**
 * Настройки кабинета в панели: общие, регистрация, поля, защита.
 */
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function update(Request $request): JsonResponse
    {
        $userFields = UserField::query()->pluck('code')->map(fn (string $code): string => 'field:'.$code)->all();
        $fieldCodes = [...array_keys(Account::BASE_FIELDS), ...$userFields];

        $data = $request->validate([
            'path' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9-]+(\/[a-z0-9-]+)*$/',
                Rule::notIn([Nexor::routePrefix(), 'api', 'storage', 'nexor', 'livewire', 'build'])],
            'registration' => ['required', 'boolean'],
            'email_verification' => ['required', 'boolean'],
            'agreement' => ['required', 'boolean'],
            'agreement_id' => ['nullable', 'required_if:agreement,true', 'integer', Rule::exists('agreements', 'id')],
            'guest_accounts' => ['required', 'boolean'],
            'sections' => ['array'],
            'sections.orders' => ['boolean'],
            'fields' => ['required', 'array'],
            'fields.*.show' => ['boolean'],
            'fields.*.required' => ['boolean'],
            'fields.*.login' => ['boolean'],
            'protection' => ['nullable', 'array'],
            'protection.captcha' => ['nullable', Rule::in([FormCaptcha::NONE, ...array_keys(FormCaptcha::drivers())])],
            'protection.yandex.client_key' => ['nullable', 'required_if:protection.captcha,yandex', 'string', 'max:255'],
            'protection.yandex.server_key' => ['nullable', 'string', 'max:255'],
            'protection.google.site_key' => ['nullable', 'required_if:protection.captcha,google', 'string', 'max:255'],
            'protection.google.secret_key' => ['nullable', 'string', 'max:255'],
            'protection.google.version' => ['nullable', 'in:v2,v3'],
            'protection.google.min_score' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'protection.nexor.length' => ['nullable', 'integer', 'min:4', 'max:8'],
        ], [
            'path.regex' => 'Адрес — латиница в нижнем регистре, цифры и дефис, части через «/».',
            'path.not_in' => 'Этот адрес занят самой CMS.',
            'agreement_id.required_if' => 'Выберите соглашение.',
        ], [
            'path' => 'адрес кабинета',
            'agreement_id' => 'соглашение',
            'protection.yandex.client_key' => 'ключ клиента',
            'protection.google.site_key' => 'ключ сайта',
        ]);

        // Секрет капчи обязателен, но маска значит «оставить прежний».
        $captcha = $data['protection']['captcha'] ?? FormCaptcha::NONE;
        $stored = Account::settings()['protection'] ?? [];

        foreach (['yandex' => 'server_key', 'google' => 'secret_key'] as $name => $key) {
            if ($captcha === $name && ! Secrets::resolve($request->input("protection.{$name}.{$key}"), $stored[$name][$key] ?? null)) {
                return response()->json([
                    'message' => 'Проверьте заполнение формы',
                    'errors' => ["protection.{$name}.{$key}" => [$name === 'yandex' ? 'Укажите ключ сервера.' : 'Укажите секретный ключ.']],
                ], 422);
            }
        }

        $fields = [];

        foreach (array_intersect_key($data['fields'], array_flip($fieldCodes)) as $code => $field) {
            $fields[$code] = [
                'show' => (bool) ($field['show'] ?? false),
                'required' => (bool) ($field['required'] ?? false),
                'login' => in_array($code, Account::LOGIN_FIELDS, true) && (bool) ($field['login'] ?? false),
            ];
        }

        $previousPath = Account::path();

        Nexor::modules()->updateSettings('account', [
            'path' => $data['path'],
            'registration' => $data['registration'],
            'email_verification' => $data['email_verification'],
            'agreement' => $data['agreement'],
            'agreement_id' => $data['agreement'] ? $data['agreement_id'] : null,
            'guest_accounts' => $data['guest_accounts'],
            'sections' => ['orders' => (bool) ($data['sections']['orders'] ?? true)],
            'fields' => $fields,
            'protection' => AccountCaptcha::fromInput($request->input('protection', [])),
        ]);

        Accounts::ensureRoles();

        // Адрес кабинета зашит в маршруты: собранный кеш маршрутов пересобираем.
        if ($previousPath !== $data['path'] && app()->routesAreCached() && class_exists(LaravelCache::class)) {
            try {
                LaravelCache::run('build', 'routes');
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        ActivityLogger::log('updated', null, 'Настройки личного кабинета');

        return response()->json(['message' => 'Настройки кабинета сохранены.'] + $this->state());
    }

    /**
     * @return array<string, mixed>
     */
    protected function state(): array
    {
        $settings = Account::settings();

        $fields = [];

        foreach (Account::BASE_FIELDS as $code => $label) {
            $fields[] = ['code' => $code, 'label' => $label, 'base' => true, 'can_login' => in_array($code, Account::LOGIN_FIELDS, true)] + Account::field($code);
        }

        foreach (Account::registrableUserFields() as $field) {
            $fields[] = ['code' => 'field:'.$field->code, 'label' => $field->name, 'base' => false, 'can_login' => false] + Account::field('field:'.$field->code);
        }

        return [
            'settings' => [
                'path' => Account::path(),
                'registration' => (bool) ($settings['registration'] ?? true),
                'email_verification' => (bool) ($settings['email_verification'] ?? false),
                'agreement' => (bool) ($settings['agreement'] ?? false),
                'agreement_id' => $settings['agreement_id'] ?? null,
                'guest_accounts' => (bool) ($settings['guest_accounts'] ?? true),
                'sections' => ['orders' => Account::section('orders')],
                'protection' => AccountCaptcha::forPanel(),
            ],
            'fields' => $fields,
            'agreements' => Agreement::query()->ordered()->get(['id', 'name', 'is_active']),
            'shop' => Accounts::shopInstalled(),
            'url' => url(Account::path()),
            'captcha_gd' => function_exists('imagecreatetruecolor'),
        ];
    }
}
