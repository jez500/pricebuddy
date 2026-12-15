<?php

namespace Tests\Feature\Services;

use App\Livewire\ScraperProviderList;
use App\Models\ScraperProviderInstance;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\Presets\CustomFetchApiProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Livewire\Livewire;
use Tests\TestCase;

class CustomFetchApiProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'custom-secret-key';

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
    private function configure(array $settings): CustomFetchApiProvider
    {
        ScraperProviderInstance::query()->updateOrCreate(
            ['key' => 'custom_fetch_api'],
            ['type' => 'custom_fetch_api', 'name' => 'Custom fetch API', 'enabled' => true, 'settings' => $settings],
        );

        $provider = resolve(ScraperProviderRegistry::class)->get('custom_fetch_api');
        $this->assertInstanceOf(CustomFetchApiProvider::class, $provider);

        return $provider;
    }

    public function test_custom_fetch_api_reads_every_option_from_settings(): void
    {
        $provider = $this->configure([
            'endpoint' => 'https://scrape.example.net/v1/scrape?region=eu',
            'method' => 'POST',
            'request_format' => 'json',
            'url_param' => 'target',
            'auth_type' => 'query',
            'auth_param' => 'token',
            'api_key' => Crypt::encryptString(self::KEY),
            'extra_params' => "render=true\nlocation.country=de\nformats=[\"rawHtml\"]\n\nnot a param",
            'response_format' => 'json',
            'html_path' => 'data.html',
            'html_base64' => true,
            'target_status_type' => 'json',
            'target_status_name' => 'data.status',
            'timeout' => '45',
            'store_option_keys' => 'proxy_type, premium',
        ]);

        $this->assertTrue($provider->isEnabled());
        $this->assertSame(45, $provider->requestTimeout());
        $this->assertSame(['api_key', 'password'], $provider->secretFields());
        $this->assertSame(['proxy_type', 'premium'], $provider->storeOptionKeys());

        $timeout = null;
        Http::fake(function (Request $request, array $options) use (&$timeout) {
            $timeout = $options['timeout'] ?? null;

            return Http::response(['data' => ['html' => base64_encode(self::PAGE), 'status' => 200]]);
        });

        $scraper = WebScraper::make('custom_fetch_api')
            ->from(self::TARGET)
            ->setUseCache(false)
            ->setOptions(['proxy_type' => 'residential', 'premium' => 'true', 'evil' => 'x'])
            ->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertSame(45, $timeout);

        Http::assertSent(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            $this->assertSame('POST', $request->method());
            $this->assertStringStartsWith('https://scrape.example.net/v1/scrape?', $request->url());
            $this->assertEquals(['region' => 'eu', 'token' => self::KEY], $query);
            $this->assertEquals([
                'render' => true,
                'location' => ['country' => 'de'],
                'formats' => ['rawHtml'],
                'proxy_type' => 'residential',
                'premium' => true,
                'target' => self::TARGET,
            ], $request->data());
            $this->assertFalse($request->hasHeader('Authorization'));

            return true;
        });
    }

    public function test_the_settings_page_shows_the_custom_fetch_api_and_encrypts_its_secrets(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->assertMountedActionModalSee('Custom fetch API');

        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: [
                'name' => 'My fetch API',
                'settings' => [
                    'endpoint' => 'https://scrape.example.net/v1',
                    'auth_type' => 'basic',
                    'api_key' => 'user',
                    'password' => 'secret-password',
                ],
                'enabled' => true,
            ], arguments: ['type' => 'custom_fetch_api'])
            ->assertHasNoActionErrors();

        $stored = (array) ScraperProviderInstance::query()->where('key', 'custom_fetch_api')->first()?->settings;
        $this->assertNotSame('secret-password', $stored['password'] ?? null);
        $this->assertSame('secret-password', Crypt::decryptString($stored['password']));
        $this->assertSame('user', Crypt::decryptString($stored['api_key']));
    }

    public function test_custom_fetch_api_is_billed_unless_the_toggle_is_off(): void
    {
        $settings = ['endpoint' => 'https://scrape.example.net/v1', 'auth_type' => 'none'];

        $this->assertTrue($this->configure($settings)->isBilled());
        $this->assertTrue($this->configure([...$settings, 'billed' => true])->isBilled());
        $this->assertFalse($this->configure([...$settings, 'billed' => false])->isBilled());
    }

    public function test_a_secret_field_keeps_its_own_helper_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->configure(['endpoint' => 'https://scrape.example.net/v1', 'auth_type' => 'basic', 'password' => Crypt::encryptString('pw')]);
        $instance = ScraperProviderInstance::query()->where('key', 'custom_fetch_api')->firstOrFail();

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertMountedActionModalSee('Only for "Basic auth, user and password". Leave blank to keep the current key.');
    }

    public function test_custom_fetch_api_is_not_configured_without_an_endpoint(): void
    {
        $provider = $this->configure([
            'endpoint' => '',
            'auth_type' => 'bearer',
            'api_key' => Crypt::encryptString(self::KEY),
        ]);

        $this->assertFalse($provider->isConfigured());
        $this->assertFalse($provider->isEnabled());
    }

    public function test_custom_fetch_api_needs_a_key_unless_the_auth_type_is_none(): void
    {
        $this->assertFalse($this->configure([
            'endpoint' => 'https://scrape.example.net/v1',
            'auth_type' => 'bearer',
        ])->isConfigured());

        $this->assertTrue($this->configure([
            'endpoint' => 'https://scrape.example.net/v1',
            'auth_type' => 'none',
        ])->isConfigured());
    }

    public function test_custom_fetch_api_with_no_auth_type_sends_no_key(): void
    {
        $provider = $this->configure([
            'endpoint' => 'http://flaresolverr:8191/v1',
            'method' => 'POST',
            'request_format' => 'json',
            'auth_type' => 'none',
            'api_key' => Crypt::encryptString(self::KEY),
            'extra_params' => "cmd=request.get\nmaxTimeout=60000",
            'response_format' => 'json',
            'html_path' => 'solution.response',
            'target_status_type' => 'json',
            'target_status_name' => 'solution.status',
        ]);

        $this->assertTrue($provider->isEnabled());

        Http::fake(['*' => Http::response(['solution' => ['response' => self::PAGE, 'status' => 200]])]);

        $scraper = WebScraper::make('custom_fetch_api')->from(self::TARGET)->setUseCache(false)->get();

        $this->assertSame(self::PAGE, $scraper->getBody());

        Http::assertSent(function (Request $request) {
            $this->assertSame('http://flaresolverr:8191/v1', $request->url());
            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertEquals(['cmd' => 'request.get', 'maxTimeout' => 60000, 'url' => self::TARGET], $request->data());
            $this->assertStringNotContainsString(self::KEY, $request->body());

            return true;
        });
    }
}
