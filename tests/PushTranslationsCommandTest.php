<?php

namespace TranslationsClient\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use TranslationsClient\TranslationsClientServiceProvider;

class PushTranslationsCommandTest extends TestCase
{
    private string $langPath;

    protected function getPackageProviders($app): array
    {
        return [TranslationsClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->langPath = sys_get_temp_dir().'/translations-client-'.uniqid();

        foreach (['de' => 'Anmelden', 'en' => 'Login', 'fr' => 'Connexion'] as $locale => $value) {
            File::ensureDirectoryExists("{$this->langPath}/{$locale}");
            File::put("{$this->langPath}/{$locale}/auth.php", "<?php return ['login' => '{$value}'];");
        }

        $app['config']->set('translations-client.url', 'https://tm.test');
        $app['config']->set('translations-client.token', 'secret');
        $app['config']->set('translations-client.lang_path', $this->langPath);
        $app['config']->set('translations-client.retries', 1);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->langPath);

        parent::tearDown();
    }

    public function test_a_timed_out_locale_does_not_stop_the_other_locales(): void
    {
        Http::fake(function (Request $request) {
            if ($request['locale'] === 'en') {
                throw new ConnectException('cURL error 28: Operation timed out', new PsrRequest('POST', $request->url()));
            }

            return Http::response(['new' => 0, 'updated' => 0, 'total' => 1]);
        });

        $this->artisan('translations:push')
            ->expectsOutputToContain('en: failed — cURL error 28')
            ->expectsOutputToContain('Failed locale(s): en')
            ->assertFailed();

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => ($request->data()['locale'] ?? null) === 'fr');
    }

    public function test_connection_errors_are_retried(): void
    {
        config(['translations-client.retries' => 2]);

        $attempts = 0;

        Http::fake(function (Request $request) use (&$attempts) {
            if (++$attempts === 1) {
                throw new ConnectException('Connection reset', new PsrRequest('POST', $request->url()));
            }

            return Http::response(['new' => 1, 'updated' => 0, 'total' => 1]);
        });

        $this->artisan('translations:push', ['--locale' => 'de'])
            ->expectsOutputToContain('de: 1 keys — 1 new, 0 updated.')
            ->assertSuccessful();

        $this->assertSame(2, $attempts);
    }

    public function test_http_errors_mark_the_locale_as_failed(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Server Error'], 500)]);

        $this->artisan('translations:push', ['--locale' => 'de'])
            ->expectsOutputToContain('de: failed — HTTP 500')
            ->assertFailed();
    }
}
