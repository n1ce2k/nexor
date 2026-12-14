<?php

namespace Nexor\Account\Console;

use Illuminate\Console\Command;
use Nexor\Account\Support\AccountMailer;
use Nexor\Account\Support\Accounts;
use Nexor\Cms\Models\MailTemplate;
use Nexor\Cms\Support\Permissions;
use Nexor\Cms\Support\TailwindSources;

/**
 * Установка модуля «Личный кабинет»: таблицы, роли, права, почтовые шаблоны.
 */
class InstallCommand extends Command
{
    protected $signature = 'nexor-account:install
                            {--no-migrate : Не запускать миграции}';

    protected $description = 'Установить модуль «Личный кабинет»';

    public function handle(): int
    {
        if (! $this->option('no-migrate')) {
            $this->components->task('Миграции', fn () => $this->callSilently('migrate', ['--force' => true]) === 0);
        }

        $this->components->task('Роли «Пользователь» и «Оптовик»', function (): bool {
            Accounts::ensureRoles();

            return true;
        });

        $this->components->task('Права', function (): bool {
            Permissions::syncStatic();

            return true;
        });

        $this->components->task('Почтовые шаблоны', fn (): bool => $this->mailTemplates());

        // Классы Tailwind страниц кабинета — в CSS сайта.
        $this->components->task('Tailwind видит шаблоны кабинета', function (): bool {
            TailwindSources::add(dirname(__DIR__, 2).'/resources/views');

            return true;
        });

        $this->newLine();
        $this->components->info('Готово. Настройки — в панели: «Личный кабинет».');
        $this->line('  На сайте: ссылка «Войти» / «Кабинет» — <fg=cyan><x-nexor-account::link /></>');
        $this->line('  Свои шаблоны страниц: <fg=cyan>php artisan vendor:publish --tag=nexor-account-views</>');

        return self::SUCCESS;
    }

    /**
     * Шаблоны писем: недостающие заводятся, правленые в панели не трогаются.
     */
    protected function mailTemplates(): bool
    {
        $sort = 900;

        foreach (AccountMailer::templates() as $code => [$name, $subject, $body]) {
            MailTemplate::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'description' => 'Модуль «Личный кабинет».',
                'subject' => $subject,
                'body' => $body,
                'body_type' => 'text',
                'is_active' => true,
                'sort' => $sort += 10,
            ]);
        }

        return true;
    }
}
