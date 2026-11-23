<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Nexor\Cms\NexorServiceProvider;
use Tests\TestCase;

/**
 * HTTPS принимает прокси, а до PHP запрос доходит по http: ссылки на стили и
 * скрипты должны всё равно строиться с https, иначе браузер их блокирует.
 */
class HttpsBehindProxyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/probe-scheme', fn () => url('/build/app.css'));
    }

    protected function tearDown(): void
    {
        URL::forceScheme(null);

        parent::tearDown();
    }

    public function test_without_settings_links_follow_the_request(): void
    {
        $this->bootWith(trust: false, forceHttps: false);

        $this->get('http://site.test/probe-scheme', ['X-Forwarded-Proto' => 'https'])
            ->assertSee('http://site.test/build/app.css', false);
    }

    public function test_a_trusted_proxy_passes_https_through(): void
    {
        $this->bootWith(trust: true, forceHttps: false);

        $this->get('http://site.test/probe-scheme', ['X-Forwarded-Proto' => 'https'])
            ->assertSee('https://site.test/build/app.css', false);
    }

    public function test_only_listed_proxies_are_trusted(): void
    {
        $this->bootWith(trust: '10.0.0.1, 10.0.0.2', forceHttps: false);

        // Запрос пришёл не от прокси из списка — заголовку не верим.
        $this->get('http://site.test/probe-scheme', ['X-Forwarded-Proto' => 'https'])
            ->assertSee('http://site.test/build/app.css', false);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->get('http://site.test/probe-scheme', ['X-Forwarded-Proto' => 'https'])
            ->assertSee('https://site.test/build/app.css', false);
    }

    public function test_forced_https_works_when_the_proxy_sends_nothing(): void
    {
        $this->bootWith(trust: false, forceHttps: 'true');

        $this->get('http://site.test/probe-scheme')
            ->assertSee('https://site.test/build/app.css', false);
    }

    /**
     * Значения из .env приходят строками — «false» не должно включать ничего.
     */
    public function test_the_word_false_switches_both_off(): void
    {
        $this->bootWith(trust: 'false', forceHttps: 'false');

        $this->get('http://site.test/probe-scheme', ['X-Forwarded-Proto' => 'https'])
            ->assertSee('http://site.test/build/app.css', false);
    }

    protected function bootWith(bool|string $trust, bool|string $forceHttps): void
    {
        config(['nexor.proxy.trust' => $trust, 'nexor.proxy.force_https' => $forceHttps]);

        $provider = new NexorServiceProvider($this->app);
        (fn () => $this->registerProxies())->call($provider);
    }
}
