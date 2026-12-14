<?php

namespace Tests\Unit\Services\Scrapers\Presets;

use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\FetchApiProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FetchApiPresetsTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'preset-key-123';

    private const string TARGET = 'https://shop.example.com/product?id=5';

    private const string PAGE = '<html><head><title>Widget</title></head><body>$9.99</body></html>';

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>, 4: array<int, string>}>
     */
    public static function presets(): array
    {
        return [
            'scrapingbee' => ['scrapingbee', 'GET', 'https://app.scrapingbee.com/api/v1', ['url' => self::TARGET, 'render_js' => 'false', 'transparent_status_code' => 'true'], ['render_js', 'premium_proxy', 'country_code']],
            'zenrows' => ['zenrows', 'GET', 'https://api.zenrows.com/v1/', ['apikey' => self::KEY, 'url' => self::TARGET], ['js_render', 'premium_proxy', 'proxy_country']],
            'scraperapi' => ['scraperapi', 'GET', 'https://api.scraperapi.com', ['api_key' => self::KEY, 'url' => self::TARGET], ['render', 'premium', 'country_code']],
            'scrapfly' => ['scrapfly', 'GET', 'https://api.scrapfly.io/scrape', ['key' => self::KEY, 'url' => self::TARGET], ['render_js', 'asp', 'country']],
            'firecrawl' => ['firecrawl', 'POST', 'https://api.firecrawl.dev/v2/scrape', ['url' => self::TARGET, 'formats' => ['rawHtml']], ['location.country', 'proxy']],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function fakeResponses(string $key, int $targetStatus): array
    {
        return match ($key) {
            'scrapfly' => [Http::response(['result' => ['content' => self::PAGE, 'status_code' => $targetStatus]])],
            'firecrawl' => [Http::response(['success' => true, 'data' => ['rawHtml' => self::PAGE, 'metadata' => ['statusCode' => $targetStatus]]])],
            default => [Http::response(self::PAGE, $targetStatus)],
        };
    }

    private function provider(string $key): FetchApiProvider
    {
        SettingsHelper::$settings = ['integrated_services' => ['scraper_providers' => [
            $key => ['enabled' => true, 'api_key' => Crypt::encryptString(self::KEY)],
        ]]];
        Once::flush();

        $provider = app(ScraperProviderRegistry::class)->get($key);
        $this->assertInstanceOf(FetchApiProvider::class, $provider);

        return $provider;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $storeKeys
     */
    #[DataProvider('presets')]
    public function test_preset_request_shape(string $key, string $method, string $endpoint, array $params, array $storeKeys): void
    {
        Http::fake(['*' => $this->fakeResponses($key, 200)[0]]);

        $provider = $this->provider($key);
        $provider->makeScraper()->from(self::TARGET)->setUseCache(false)->get();

        $this->assertSame($storeKeys, $provider->storeOptionKeys());
        $this->assertTrue($provider->isBilled());
        $this->assertStringContainsString('billed', $provider->description());

        Http::assertSent(function (Request $request) use ($method, $endpoint, $params, $key) {
            $this->assertSame($method, $request->method());
            $this->assertStringStartsWith($endpoint, $request->url());

            if ($method === 'GET') {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $this->assertEquals($params, $query);
            } else {
                $this->assertEquals($params, $request->data());
            }

            if (in_array($key, ['scrapingbee', 'firecrawl'], true)) {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::KEY));
            } else {
                $this->assertFalse($request->hasHeader('Authorization'));
            }

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $storeKeys
     */
    #[DataProvider('presets')]
    public function test_preset_reads_the_html_and_status(string $key, string $method, string $endpoint, array $params, array $storeKeys): void
    {
        $provider = $this->provider($key);

        // One sequence: a second Http::fake() call adds a callback after the first one,
        // so the first wildcard would answer both scrapes.
        Http::fake(['*' => Http::sequence([$this->fakeResponses($key, 200)[0], $this->fakeResponses($key, 404)[0]])]);
        $ok = $provider->makeScraper()->from(self::TARGET)->setUseCache(false)->get();
        $this->assertSame(self::PAGE, $ok->getBody());
        $this->assertSame([], $ok->getErrors());

        $notFound = $provider->makeScraper()->from(self::TARGET)->setUseCache(false)->get();
        $this->assertSame(self::PAGE, $notFound->getBody());
        $this->assertSame([], $notFound->getErrors());
    }

    public function test_all_presets_are_registered(): void
    {
        $registry = app(ScraperProviderRegistry::class);

        foreach (['scrapingbee', 'zenrows', 'scraperapi', 'scrapfly', 'firecrawl', 'custom_fetch_api'] as $key) {
            $this->assertTrue($registry->has($key), $key);
        }
    }
}
