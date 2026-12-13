<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Nexor\Cms\Support\Licensing;
use Nexor\Cms\Support\RootHtaccess;
use ReflectionProperty;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // С собранным кешем конфигурации Laravel не видит настроек phpunit.xml:
        // тесты ушли бы в рабочую базу из .env, и RefreshDatabase стёр бы её.
        // Проверка — до parent::setUp(), то есть до любого обращения к базе.
        if (is_file(dirname(__DIR__).'/bootstrap/cache/config.php')) {
            $this->fail('Собран кеш конфигурации (bootstrap/cache/config.php) — тесты ушли бы в рабочую базу. '
                .'Выполните php artisan config:clear и запустите тесты снова.');
        }

        parent::setUp();

        // Установка CMS ставит корневой .htaccess — в тестах он ложится во
        // временную папку, а не в настоящий корень проекта.
        RootHtaccess::usePath(storage_path('framework/testing/root.htaccess'));
        @unlink(RootHtaccess::path());
        @unlink(RootHtaccess::path().'.bak');
    }

    protected function tearDown(): void
    {
        @unlink(RootHtaccess::path());
        @unlink(RootHtaccess::path().'.bak');
        RootHtaccess::usePath(null);

        // Тест мог подменить издателя лицензий своим — следующему он не нужен.
        (new ReflectionProperty(Licensing::class, 'issuer'))->setValue(null, null);
        Licensing::flush();

        parent::tearDown();
    }
}
