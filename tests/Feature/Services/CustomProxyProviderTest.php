<?php

namespace Tests\Feature\Services;

use App\Filament\Pages\AppSettingsPage;
use App\Models\ScraperProviderInstance;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\Presets\CustomProxyProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\ProxiedWebScraperHttp;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Once;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Livewire\Livewire;
use Tests\TestCase;

class CustomProxyProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'p:y';

    private const string TARGET = 'https://shop.example.com/product';

    private const string PAGE = '<html><head><title>Widget</title></head><body>$9.99</body></html>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeHostResolution();
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function configure(array $settings = []): CustomProxyProvider
    {
        ScraperProviderInstance::query()->updateOrCreate(['key' => 'custom_proxy'], [
            'type' => 'custom_proxy',
            'name' => 'Custom proxy',
            'enabled' => true,
            'settings' => [
                'host' => 'proxy.test',
                'port' => '8080',
                'username' => 'u@x',
                'password' => Crypt::encryptString(self::PASSWORD),
                ...$settings,
            ],
        ]);

        $provider = resolve(ScraperProviderRegistry::class)->get('custom_proxy');
        $this->assertInstanceOf(CustomProxyProvider::class, $provider);

        return $provider;
    }

    /**
     * Fake every request with the page, and collect the Guzzle options of each one.
     *
     * @return \ArrayObject<int, array<string, mixed>>
     */
    private function captureRequestOptions(): \ArrayObject
    {
        $captured = new \ArrayObject;

        Http::fake(function (Request $request, array $options) use ($captured) {
            $captured[] = $options;

            return Http::response(self::PAGE);
        });

        return $captured;
    }

    public function test_the_provider_reads_its_settings(): void
    {
        $provider = $this->configure();

        $this->assertTrue($provider->isEnabled());
        $this->assertFalse($provider->isBilled());
        $this->assertTrue($provider->returnsHtml());
        $this->assertTrue($provider->verifyTls());
        $this->assertSame(['password'], $provider->secretFields());
        $this->assertSame('http://u%40x:p%3Ay@proxy.test:8080', $provider->proxyUrl());
        $this->assertInstanceOf(ProxiedWebScraperHttp::class, $provider->makeScraper());
    }

    public function test_the_proxy_url_has_no_credentials_without_a_username(): void
    {
        $provider = $this->configure(['username' => '', 'password' => null]);

        $this->assertSame('http://proxy.test:8080', $provider->proxyUrl());
    }

    public function test_a_stored_null_verify_tls_keeps_tls_checks_on(): void
    {
        $this->assertTrue($this->configure(['verify_tls' => null])->verifyTls());
        $this->assertTrue($this->configure(['verify_tls' => true])->verifyTls());
        $this->assertFalse($this->configure(['verify_tls' => false])->verifyTls());
    }

    public function test_the_host_drops_a_scheme_and_a_trailing_slash(): void
    {
        $this->assertSame(
            'http://u%40x:p%3Ay@proxy.example.com:8080',
            $this->configure(['host' => ' http://proxy.example.com/ '])->proxyUrl()
        );
        $this->assertSame('proxy.example.com', $this->configure(['host' => 'HTTPS://proxy.example.com//'])->host());
    }

    public function test_an_ipv6_host_is_bracketed(): void
    {
        $this->assertSame('http://u%40x:p%3Ay@[2001:db8::1]:8080', $this->configure(['host' => '2001:db8::1'])->proxyUrl());
        $this->assertSame('[2001:db8::1]', $this->configure(['host' => '[2001:db8::1]'])->host());
        $this->assertSame('203.0.113.7', $this->configure(['host' => '203.0.113.7'])->host());
    }

    public function test_the_settings_form_rejects_a_host_with_credentials_or_a_path_and_a_fractional_port(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->actingAs(User::factory()->admin()->create());
        $path = 'integrated_services.scraper_providers.custom_proxy.';

        $fill = fn (string $host, string $port) => Livewire::test(AppSettingsPage::class)
            ->fillForm([$path.'enabled' => true, $path.'host' => $host, $path.'port' => $port])
            ->call('save');

        $fill('user@proxy.example.com', '8080')->assertHasFormErrors([$path.'host']);
        $fill('proxy.example.com/path', '8080')->assertHasFormErrors([$path.'host']);
        $fill('proxy.example.com', '80.5')->assertHasFormErrors([$path.'port']);
        $fill('proxy.example.com', '70000')->assertHasFormErrors([$path.'port']);
        $fill('http://proxy.example.com/', '8080')->assertHasNoFormErrors();
    }

    public function test_the_provider_needs_a_host_and_a_port(): void
    {
        $this->assertFalse($this->configure(['host' => ''])->isEnabled());
        $this->assertFalse($this->configure(['port' => ''])->isEnabled());
    }

    public function test_the_request_goes_through_the_proxy(): void
    {
        $this->configure();
        $captured = $this->captureRequestOptions();

        $scraper = WebScraper::make('custom_proxy')->from(self::TARGET)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertCount(1, $captured);
        $this->assertSame('http://u%40x:p%3Ay@proxy.test:8080', $captured[0]['proxy']);
        $this->assertTrue($captured[0]['verify']);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::TARGET);
    }

    public function test_verify_tls_off_sets_verify_false(): void
    {
        $this->configure(['verify_tls' => false]);
        $captured = $this->captureRequestOptions();

        WebScraper::make('custom_proxy')->from(self::TARGET)->setUseCache(false)->get();

        $this->assertCount(1, $captured);
        $this->assertFalse($captured[0]['verify']);
    }

    public function test_a_private_target_is_still_refused(): void
    {
        $this->configure();
        $this->fakeHostResolution(['internal.example.net' => ['10.0.0.5']]);
        Http::fake(['*' => Http::response(self::PAGE)]);

        $scraper = WebScraper::make('custom_proxy')->from('http://internal.example.net/')->setUseCache(false)->get();

        Http::assertNothingSent();
        $this->assertSame('', $scraper->getBody());
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_the_ip_pin_is_not_applied_through_a_proxy(): void
    {
        $this->configure();
        $captured = $this->captureRequestOptions();

        WebScraper::make('custom_proxy')->from(self::TARGET)->setUseCache(false)->get();

        $this->assertCount(1, $captured);
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, $captured[0]['curl'] ?? []);
        $this->assertFalse($captured[0]['allow_redirects']);
    }

    public function test_redirects_are_still_checked(): void
    {
        $this->configure();
        Http::fake([
            'shop.example.com/*' => Http::response('', 301, ['Location' => 'http://10.0.0.1/']),
            '*' => Http::response('internal secret'),
        ]);

        $scraper = WebScraper::make('custom_proxy')->from(self::TARGET)->setUseCache(false)->get();

        Http::assertSentCount(1);
        $this->assertSame('', $scraper->getBody());
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_the_password_is_not_in_errors(): void
    {
        $this->configure();
        Log::spy();
        Http::fake(function (Request $request) {
            throw new ConnectException(
                'cURL error 7: Failed to connect to http://u%40x:p%3Ay@proxy.test:8080 with password '.self::PASSWORD,
                $request->toPsrRequest()
            );
        });

        $scraper = WebScraper::make('custom_proxy')->from(self::TARGET)->setUseCache(false)->get();

        $message = (string) data_get($scraper->getErrors(), '0.message');
        $this->assertStringContainsString('Failed to connect', $message);
        $this->assertStringContainsString('***', $message);
        $this->assertStringNotContainsString(self::PASSWORD, $message);
        $this->assertStringNotContainsString('p%3Ay', $message);

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $logged): bool => str_contains($logged, 'Failed to connect')
                && ! str_contains($logged, self::PASSWORD)
                && ! str_contains($logged, 'p%3Ay')
        );
    }
}
