<?php

namespace Tests\Feature\Services;

use App\Enums\ScraperService;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Models\Store;
use App\Models\User;
use App\Rules\StoreUrl;
use App\Services\AutoCreateStore;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\ScraperTrait;

/**
 * The scrapers must not fetch internal, loopback, link-local or reserved hosts
 * (GHSA-c8hc-gpm6-fx5g). They check the URL itself, every redirect, and connect
 * only to the address that they checked.
 */
class ScrapeUrlSsrfGuardTest extends TestCase
{
    use RefreshDatabase;
    use ScraperTrait;

    protected const string PRODUCT_PAGE = '<html><head><meta property="og:title" content="Test product"><meta property="og:price:amount" content="10.00"></head></html>';

    protected function makeStore(string $domain, ScraperService $service = ScraperService::Http): Store
    {
        return Store::factory()->createOne([
            'domains' => [['domain' => $domain]],
            'settings' => [
                'scraper_service' => $service->value,
                'scraper_service_settings' => '',
            ],
        ]);
    }

    public function test_http_scrape_refuses_a_hostname_that_resolves_to_a_private_address(): void
    {
        $this->fakeHostResolution(['victim.example.com' => ['10.0.0.5']]);
        $this->makeStore('victim.example.com');
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('http://victim.example.com/secret.txt')->setMaxAttempts(1)->scrape();

        Http::assertNothingSent();
        $this->assertEmpty($result['title'] ?? null);
        $this->assertSame('URL points to an internal or reserved host', data_get($result, 'errors.0.message'));
    }

    public function test_http_scrape_refuses_the_cloud_metadata_address(): void
    {
        $this->makeStore('169.254.169.254');
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        ScrapeUrl::new('http://169.254.169.254/latest/meta-data/')->setMaxAttempts(1)->scrape();

        Http::assertNothingSent();
    }

    public function test_browser_scrape_refuses_a_private_address_without_calling_the_scraper_service(): void
    {
        $this->makeStore('192.168.1.10', ScraperService::Api);
        Http::fake(['*' => Http::response(['content' => self::PRODUCT_PAGE])]);

        ScrapeUrl::new('http://192.168.1.10/admin')->setMaxAttempts(1)->scrape();

        Http::assertNothingSent();
    }

    /**
     * The browser in the scraper service follows redirects itself. The page it
     * ends on must be public, or its content is not used (GHSA-3phc-24qq-mx3m,
     * GHSA-xg58-5fmq-77gf).
     */
    public function test_browser_scrape_discards_a_page_that_redirected_to_an_internal_address(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34'], 'internal.example.com' => ['10.0.0.5']]);
        $store = $this->makeStore('shop.example.com', ScraperService::Api);

        $finalUrls = ['http://169.254.169.254/latest/meta-data/', 'http://internal.example.com/secret', 'http://[0:0:0:0:0:ffff:7f00:1]/'];

        // The service answers as if each /redirect-N page redirected to final URL N.
        Http::fake(fn (Request $request) => Http::response([
            'url' => $finalUrls[(int) substr((string) $request['url'], -1)],
            'fullContent' => self::PRODUCT_PAGE,
        ]));

        foreach ($finalUrls as $index => $finalUrl) {
            // A new URL each time, so the scraper cache does not answer.
            $result = ScrapeUrl::new('https://shop.example.com/redirect-'.$index)->setMaxAttempts(1)->scrape(['store' => $store]);

            $this->assertEmpty($result['title'] ?? null, $finalUrl);
            $this->assertEmpty($result['body'] ?? null, $finalUrl);
            $this->assertSame('URL points to an internal or reserved host', data_get($result, 'errors.0.message'), $finalUrl);
        }
    }

    public function test_a_refused_browser_scrape_is_not_cached(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34']]);
        $store = $this->makeStore('shop.example.com', ScraperService::Api);
        Http::fake(['*' => Http::response(['url' => 'http://169.254.169.254/', 'fullContent' => self::PRODUCT_PAGE])]);

        foreach ([1, 2] as $attempt) {
            $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

            $this->assertSame('URL points to an internal or reserved host', data_get($result, 'errors.0.message'), "Attempt {$attempt}");
        }

        Http::assertSentCount(2);
    }

    public function test_browser_scrape_discards_a_page_when_the_service_does_not_report_the_final_url(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34']]);
        $store = $this->makeStore('shop.example.com', ScraperService::Api);
        Http::fake(['*' => Http::response(['fullContent' => self::PRODUCT_PAGE])]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertEmpty($result['title'] ?? null);
        $this->assertNotEmpty(data_get($result, 'errors.0.message'));
    }

    public function test_browser_scrape_keeps_a_page_that_redirected_to_a_public_address(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34'], 'www.shop.example.com' => ['93.184.216.35']]);
        $store = $this->makeStore('shop.example.com', ScraperService::Api);
        Http::fake(['*' => Http::response(['url' => 'https://www.shop.example.com/product', 'fullContent' => self::PRODUCT_PAGE])]);

        $result = ScrapeUrl::new('http://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('Test product', $result['title'] ?? null);
    }

    public function test_a_browser_scraper_option_cannot_replace_the_checked_url(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34']]);
        $store = $this->makeStore('shop.example.com', ScraperService::Api);
        $store->update(['settings' => [...$store->settings, 'scraper_service_settings' => "sleep=1000\nurl=http://10.0.0.1/admin"]]);
        Http::fake(['*' => Http::response(['content' => self::PRODUCT_PAGE])]);

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store->fresh()]);

        Http::assertSent(fn (Request $request): bool => $request['url'] === 'https://shop.example.com/product' && (string) $request['sleep'] === '1000');
        Http::assertNotSent(fn (Request $request): bool => $request['url'] === 'http://10.0.0.1/admin');
    }

    public function test_a_redirect_to_an_internal_address_is_not_followed(): void
    {
        Http::fake([
            'shop.example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            '*' => Http::response('metadata secret'),
        ]);

        $scraper = WebScraper::http()->from('https://shop.example.com/product')->setUseCache(false)->get();

        Http::assertSentCount(1);
        $this->assertSame('', $scraper->getBody());
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_a_redirect_to_a_hostname_that_resolves_internally_is_not_followed(): void
    {
        $this->fakeHostResolution(['internal.example.net' => ['127.0.0.1']]);
        Http::fake([
            'shop.example.com/*' => Http::response('', 301, ['Location' => 'http://internal.example.net/']),
            '*' => Http::response('internal secret'),
        ]);

        WebScraper::http()->from('https://shop.example.com/product')->setUseCache(false)->get();

        Http::assertSentCount(1);
    }

    public function test_a_relative_redirect_to_a_public_page_is_followed(): void
    {
        Http::fake([
            'shop.example.com/old' => Http::response('', 301, ['Location' => '/new']),
            'shop.example.com/new' => Http::response(self::PRODUCT_PAGE),
        ]);

        $scraper = WebScraper::http()->from('https://shop.example.com/old')->setUseCache(false)->get();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://shop.example.com/new');
        $this->assertSame(self::PRODUCT_PAGE, $scraper->getBody());
    }

    public function test_the_scraper_stops_after_too_many_redirects(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => '/loop'])]);

        $scraper = WebScraper::http()->from('https://shop.example.com/loop')->setUseCache(false)->get();

        Http::assertSentCount(6);
        $this->assertSame('Too many redirects', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_store_cookies_are_not_sent_to_a_different_host_after_a_redirect(): void
    {
        Http::fake([
            'shop.example.com/*' => Http::response('', 302, ['Location' => 'https://cdn.example.org/page']),
            'cdn.example.org/*' => Http::response(self::PRODUCT_PAGE),
        ]);

        WebScraper::http()->from('https://shop.example.com/product')->setCookies('session=abc')->setUseCache(false)->get();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://shop.example.com/product' && $request->header('Cookie') === ['session=abc']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://cdn.example.org/page' && ! $request->hasHeader('Cookie'));
    }

    public function test_the_request_connects_only_to_the_address_the_guard_checked(): void
    {
        $this->fakeHostResolution(['shop.example.com' => ['93.184.216.34']]);
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        WebScraper::http()->from('https://shop.example.com/product')->setUseCache(false)->get();

        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(['shop.example.com:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_auto_create_store_does_not_fetch_an_internal_url(): void
    {
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $this->assertFalse(AutoCreateStore::canAutoCreateFromUrl('http://10.1.2.3/product'));

        Http::assertNothingSent();
    }

    public function test_the_store_url_rule_rejects_an_internal_url_before_any_scrape(): void
    {
        $this->fakeHostResolution(['victim.example.com' => ['172.16.0.9']]);
        $this->makeStore('victim.example.com');
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $validator = Validator::make(['url' => 'http://victim.example.com/'], ['url' => [new StoreUrl]]);

        $this->assertTrue($validator->fails());
        $this->assertSame('The url must not point to an internal or reserved host.', $validator->errors()->first('url'));
        Http::assertNothingSent();
    }

    public function test_a_low_privilege_user_cannot_make_the_server_fetch_an_internal_url(): void
    {
        $this->actingAs(User::factory()->create());
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        Livewire::test(CreateProduct::class)
            ->fillForm(['url' => 'http://169.254.169.254/latest/meta-data/'])
            ->call('create')
            ->assertHasFormErrors(['url']);

        Http::assertNothingSent();
    }

    public function test_private_hosts_are_fetched_when_the_config_allows_them(): void
    {
        config()->set('price_buddy.allow_private_scrape_hosts', true);
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $scraper = WebScraper::http()->from('http://192.168.1.10/product')->setUseCache(false)->get();

        Http::assertSentCount(1);
        $this->assertSame(self::PRODUCT_PAGE, $scraper->getBody());
    }
}
