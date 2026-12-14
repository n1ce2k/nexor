<?php

namespace Nexor\Account\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Nexor\Cms\Mail\FormMessage;
use Nexor\Cms\Models\MailTemplate;
use Nexor\Cms\Models\Setting;
use Throwable;

/**
 * Письма кабинета. Тексты — в «Почтовых шаблонах» панели; без шаблона уходит
 * текст по умолчанию, чтобы ссылка всё равно дошла.
 */
class AccountMailer
{
    public const VERIFY = 'ACCOUNT_VERIFY';

    public const PASSWORD = 'ACCOUNT_PASSWORD';

    public const EMAIL_CHANGE = 'ACCOUNT_EMAIL_CHANGE';

    public const CREATED = 'ACCOUNT_CREATED';

    /**
     * Шаблоны для установки: код => [название, тема, текст].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function templates(): array
    {
        return [
            self::VERIFY => [
                'Кабинет: подтверждение e-mail',
                'Подтвердите e-mail на сайте #SITE_NAME#',
                "Здравствуйте, #NAME#!\n\nВы зарегистрировались на сайте #SITE_NAME#. Подтвердите адрес, перейдя по ссылке:\n#LINK#\n\nСсылка действует 3 дня. Если вы не регистрировались — просто удалите это письмо.",
            ],
            self::PASSWORD => [
                'Кабинет: восстановление пароля',
                'Восстановление пароля на сайте #SITE_NAME#',
                "Здравствуйте, #NAME#!\n\nЧтобы задать новый пароль, перейдите по ссылке:\n#LINK#\n\nСсылка действует 1 час и сработает один раз. Если вы не просили сменить пароль — просто удалите это письмо.",
            ],
            self::EMAIL_CHANGE => [
                'Кабинет: смена e-mail',
                'Подтвердите новый e-mail на сайте #SITE_NAME#',
                "Здравствуйте, #NAME#!\n\nВ личном кабинете на сайте #SITE_NAME# указан новый адрес — #EMAIL#. Подтвердите его по ссылке:\n#LINK#\n\nСсылка действует 1 час. Если вы ничего не меняли — просто удалите это письмо.",
            ],
            self::CREATED => [
                'Кабинет: аккаунт создан при заказе',
                'Ваш личный кабинет на сайте #SITE_NAME#',
                "Здравствуйте, #NAME#!\n\nПри оформлении заказа для вас создан личный кабинет: в нём видны ваши заказы и их статус.\n\nЗадайте пароль по ссылке:\n#LINK#\n\nСсылка действует 7 дней. Войти можно и позже — через «Забыли пароль?» на странице входа.",
            ],
        ];
    }

    /**
     * @param  array<string, string>  $data  #LINK#, #EMAIL# и прочее для шаблона.
     */
    public static function send(Model $user, string $code, array $data, ?string $to = null): bool
    {
        $data += [
            'name' => (string) ($user->name ?: 'покупатель'),
            'email' => (string) $user->email,
            'site_name' => (string) Setting::get('site.name', config('app.name')),
            'site_url' => url('/'),
        ];

        [, $subject, $body] = self::templates()[$code];

        try {
            $template = MailTemplate::query()->where('code', $code)->active()->first();

            Mail::to($to ?? $user->email)->send(new FormMessage(
                subjectLine: $template?->render('subject', $data) ?: self::fill($subject, $data),
                body: $template?->render('body', $data) ?: self::fill($body, $data),
                // Без data: FormMessage ставит из неё «ответить», а отвечать
                // пользователю самому себе незачем.
                isHtml: (bool) $template?->isHtml(),
            ));

            return true;
        } catch (Throwable $exception) {
            Log::error('Кабинет: не удалось отправить письмо '.$code.': '.$exception->getMessage());

            return false;
        }
    }

    /**
     * @param  array<string, string>  $data
     */
    protected static function fill(string $text, array $data): string
    {
        foreach ($data as $key => $value) {
            $text = str_replace('#'.strtoupper($key).'#', $value, $text);
        }

        return $text;
    }
}
