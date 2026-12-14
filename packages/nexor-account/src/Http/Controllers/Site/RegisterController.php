<?php

namespace Nexor\Account\Http\Controllers\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Nexor\Account\Support\Account;
use Nexor\Account\Support\AccountCaptcha;
use Nexor\Account\Support\AccountLinks;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\Accounts;
use Nexor\Account\Support\LoginIdentifier;
use Nexor\Cms\Models\Agreement;
use Nexor\Cms\Models\UserField;
use Nexor\Cms\Support\ActivityLogger;
use Nexor\Cms\Support\FormCaptcha;
use Nexor\Cms\Support\UserFields;

/**
 * Регистрация на сайте: поля, обязательность и способы входа — из настроек.
 */
class RegisterController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('account.index');
        }

        abort_unless(Account::registrationOpen(), 404);

        return view('nexor-account::pages.register', [
            'fields' => collect(Account::BASE_FIELDS)
                ->map(fn (string $label, string $code): array => ['code' => $code, 'label' => $label] + Account::field($code))
                ->filter(fn (array $field): bool => $field['show'])
                ->values(),
            'userFields' => Account::registrationUserFields(),
            'requiredUserFields' => Account::registrationUserFields()
                ->filter(fn (UserField $field): bool => Account::field('field:'.$field->code)['required'])
                ->pluck('code')
                ->all(),
            'agreement' => $this->agreement(),
            'captcha' => AccountCaptcha::viewData(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Account::registrationOpen(), 404);

        $userFields = Account::registrationUserFields();

        $validated = $request->validate(
            $this->rules($userFields),
            ['login.not_regex' => 'Логин не может состоять из одних цифр — его спутают с телефоном.', 'login.regex' => 'Логин — латиница, цифры, точка, дефис и подчёркивание.'],
            ['name' => 'имя', 'email' => 'e-mail', 'phone' => 'телефон', 'login' => 'логин', 'password' => 'пароль', 'agreement' => 'согласие'] + UserFields::attributes($userFields),
        );

        // Капча — после проверки полей: незачем тратить её на форму с ошибками.
        if ($error = AccountCaptcha::verify([
            'token' => $request->input('captcha_token'),
            'id' => $request->input('captcha_id'),
            'answer' => $request->input('captcha_answer'),
        ], $request->ip())) {
            throw ValidationException::withMessages([FormCaptcha::ERROR_KEY => $error]);
        }

        // Не больше пяти регистраций в час с одного адреса.
        $key = 'account-register:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Слишком много регистраций с вашего адреса — попробуйте позже.']);
        }

        RateLimiter::hit($key, 3600);

        $user = DB::transaction(function () use ($validated, $request, $userFields) {
            $user = Accounts::create($validated, $validated['password']);
            UserFields::save($user, $request, $userFields);

            return $user;
        });

        ActivityLogger::created($user, 'Регистрация на сайте');

        if (Account::verifiesEmail()) {
            AccountMailer::send($user, AccountMailer::VERIFY, ['link' => AccountLinks::verify($user)]);

            return redirect()->route('account.verify.notice')->with('account.email', $user->email);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('account.index')->with('account.status', 'Добро пожаловать! Аккаунт создан.');
    }

    /**
     * @param  Collection<int, UserField>  $userFields
     * @return array<string, mixed>
     */
    protected function rules(Collection $userFields): array
    {
        $loginFields = Account::loginFields();
        $field = fn (string $code): array => Account::field($code);
        $presence = fn (string $code): string => $field($code)['required'] ? 'required' : 'nullable';

        $rules = [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];

        if ($field('name')['show']) {
            $rules['name'] = [$presence('name'), 'string', 'max:255'];
        }

        if ($field('phone')['show']) {
            $rules['phone'] = [$presence('phone'), 'string', 'max:30', 'regex:/^\+?[\d\s()\-]{7,}$/'];

            // Телефоном входят — значит, он у каждого свой.
            if (in_array('phone', $loginFields, true)) {
                $rules['phone'][] = function (string $attribute, mixed $value, \Closure $fail): void {
                    $digits = LoginIdentifier::phoneDigits((string) $value);

                    if ($digits !== '' && DB::table('users')->where('phone_digits', $digits)->exists()) {
                        $fail('Этот телефон уже зарегистрирован.');
                    }
                };
            }
        }

        if ($field('login')['show']) {
            $rules['login'] = [$presence('login'), 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/', 'not_regex:/^[\d.\-]+$/', Rule::unique('users', 'login')];
        }

        if ($this->agreement() !== null) {
            $rules['agreement'] = ['accepted'];
        }

        // Поля пользователей: правила типа — из ядра, обязательность — из настроек кабинета.
        foreach (UserFields::rules($userFields) as $key => $fieldRules) {
            $code = explode('.', $key)[1] ?? '';
            $required = $field('field:'.$code)['required'];

            if (str_ends_with($key, '.*')) {
                $rules[$key] = $fieldRules;

                continue;
            }

            $fieldRules = array_values(array_filter($fieldRules, fn ($rule): bool => ! in_array($rule, ['required', 'nullable'], true)));
            $rules[$key] = [$required ? 'required' : 'nullable', ...$fieldRules];
        }

        return $rules;
    }

    /**
     * Соглашение для галочки или null, если согласие выключено.
     *
     * @return array<string, mixed>|null
     */
    protected function agreement(): ?array
    {
        $settings = Account::settings();

        if (! ($settings['agreement'] ?? false) || ! ($settings['agreement_id'] ?? null)) {
            return null;
        }

        $agreement = Agreement::query()->active()->find($settings['agreement_id']);

        return $agreement ? [
            'name' => 'agreement',
            'parts' => $agreement->labelParts(),
            'popup' => true,
            'url' => $agreement->url(),
            'model' => $agreement,
            'modalId' => 'account-agreement',
            'checked' => (bool) old('agreement'),
        ] : null;
    }
}
