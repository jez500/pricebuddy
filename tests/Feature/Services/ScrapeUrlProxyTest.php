<?php

namespace Tests\Feature\Services;

use App\Enums\ScraperService;
use App\Models\ProductSource;
use App\Models\Store;
use App\Services\Scrapers\Utf8WebScraperHttp;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Tests\TestCase;

/**
 * A store's proxy setting is sent through a proxy server by the HTTP scraper.
 * It is not used by the browser scraper, which makes its own requests.
 */
class ScrapeUrlProxyTest extends TestCase
{
    use RefreshDatabase;

    protected const string PRODUCT_PAGE = '<html><head><meta property="og:title" content="Test product"><meta property="og:price:amount" content="10.00"></head><body>product</body></html>';

    protected function makeStore(?string $proxy): Store
    {
        return Store::factory()->createOne([
            'domains' => [['domain' => 'shop.example.com']],
            'settings' => [
                'scraper_service' => ScraperService::Http->value,
                'scraper_service_settings' => '',
                'proxy' => $proxy,
            ],
        ]);
    }

    public function test_a_store_proxy_is_used_for_the_http_scrape(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);

        // The store is passed explicitly as the store test does: finding it by
        // domain needs the JSON domain filter, which only MySQL/Postgres support.
        $store = $this->makeStore('http://proxy.example.com:3128');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('Test product', $result['title'] ?? null);
        $this->assertSame('http://proxy.example.com:3128', $options['proxy'] ?? null);
        // An http proxy resolves the target itself, so the target is not
        // pinned, but the proxy endpoint is pinned to the address the guard
        // checked, so it cannot rebind to a private address after the check.
        $this->assertSame(['proxy.example.com:3128:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    public function test_a_proxy_that_resolves_the_target_is_refused_without_explicit_trust(): void
    {
        $store = $this->makeStore('http://proxy.example.com:3128');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_socks5_proxy_is_pinned_to_the_checked_address(): void
    {
        // socks5 (unlike socks5h) makes curl resolve the target locally, so the
        // request can still be pinned to the address the guard checked.
        $store = $this->makeStore('socks5://proxy.example.com:1080');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('socks5://proxy.example.com:1080', $options['proxy'] ?? null);
        // Both the target and the proxy endpoint are pinned to checked addresses.
        $this->assertSame([
            'shop.example.com:443:93.184.216.34',
            'proxy.example.com:1080:93.184.216.34',
        ], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    public function test_a_socks5h_proxy_that_resolves_the_target_is_refused_without_explicit_trust(): void
    {
        $store = $this->makeStore('socks5h://proxy.example.com:1080');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_trusted_proxy_must_not_point_at_a_private_endpoint(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);

        $store = $this->makeStore('http://127.0.0.1:8080');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_trusted_proxy_hostname_resolving_to_a_private_address_is_refused(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        $this->fakeHostResolution(['proxy.internal' => ['10.0.0.5']]);

        $store = $this->makeStore('http://proxy.internal:3128');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_trusted_proxy_hostname_is_pinned_to_the_checked_address(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        $this->fakeHostResolution(['proxy.example.com' => ['8.8.8.8']]);

        $store = $this->makeStore('http://proxy.example.com:3128');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('http://proxy.example.com:3128', $options['proxy'] ?? null);
        $this->assertSame(['proxy.example.com:3128:8.8.8.8'], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    public function test_a_trusted_proxy_hostname_that_cannot_be_resolved_is_refused(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        $this->fakeHostResolution(['proxy.example.com' => []]);

        $store = $this->makeStore('http://proxy.example.com:3128');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_trusted_proxy_with_an_ipv4_mapped_loopback_address_is_refused(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);

        // 0:0:0:0:0:ffff:7f00:1 encodes 127.0.0.1 in expanded form.
        $store = $this->makeStore('http://[0:0:0:0:0:ffff:7f00:1]:8080');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_a_trusted_proxy_with_an_ipv4_mapped_public_address_is_allowed(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);

        // 0:0:0:0:0:ffff:5db8:d822 encodes the public address 93.184.216.34.
        $store = $this->makeStore('http://[0:0:0:0:0:ffff:5db8:d822]:8080');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('http://[0:0:0:0:0:ffff:5db8:d822]:8080', $options['proxy'] ?? null);
    }

    public function test_an_operator_allowed_private_proxy_hostname_is_pinned_to_the_checked_address(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        config()->set('price_buddy.trusted_proxy_hosts', ['proxy.internal']);
        $this->fakeHostResolution(['proxy.internal' => ['10.0.0.5']]);

        $store = $this->makeStore('http://proxy.internal:3128');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('http://proxy.internal:3128', $options['proxy'] ?? null);
        $this->assertSame(['proxy.internal:3128:10.0.0.5'], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    public function test_an_operator_allowed_proxy_hostname_that_cannot_be_resolved_is_refused(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        config()->set('price_buddy.trusted_proxy_hosts', ['proxy.internal']);
        $this->fakeHostResolution(['proxy.internal' => []]);

        $store = $this->makeStore('http://proxy.internal:3128');

        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        Http::assertNothingSent();
        $this->assertStringContainsString('Proxy must enforce the target address check', (string) data_get($result, 'errors.0.message'));
    }

    public function test_an_operator_allowed_private_proxy_endpoint_is_trusted(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);
        config()->set('price_buddy.trusted_proxy_hosts', ['127.0.0.1']);

        $store = $this->makeStore('http://127.0.0.1:8080');
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertSame('http://127.0.0.1:8080', $options['proxy'] ?? null);
    }

    public function test_a_store_without_a_proxy_is_scraped_direct(): void
    {
        $store = $this->makeStore(null);
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(self::PRODUCT_PAGE);
        });

        ScrapeUrl::new('https://shop.example.com/product')->setMaxAttempts(1)->scrape(['store' => $store]);

        $this->assertArrayNotHasKey('proxy', $options);
        $this->assertSame(['shop.example.com:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    public function test_a_bare_proxy_address_is_treated_as_an_http_proxy(): void
    {
        $scraper = resolve(Utf8WebScraperHttp::class);

        $this->assertSame('http://proxy.example.com:3128', $scraper->setProxy('proxy.example.com:3128')->getProxy());
        $this->assertSame('socks5://proxy.example.com:1080', $scraper->setProxy('socks5://proxy.example.com:1080')->getProxy());
        $this->assertNull($scraper->setProxy('')->getProxy());
        $this->assertNull($scraper->setProxy(null)->getProxy());
    }

    public function test_a_page_fetched_through_a_proxy_is_not_served_from_the_direct_cache(): void
    {
        config()->set('price_buddy.trust_proxy_target_resolution', true);

        Http::fake(function (Request $request, array $requestOptions) {
            return Http::response(isset($requestOptions['proxy']) ? 'through the proxy' : 'direct');
        });

        $direct = WebScraper::http()->from('https://shop.example.com/product')->get();

        /** @var Utf8WebScraperHttp $proxied */
        $proxied = WebScraper::http()->from('https://shop.example.com/product');
        $proxied->setProxy('http://proxy.example.com:3128');
        $proxied = $proxied->get();

        $this->assertSame('direct', $direct->getBody());
        $this->assertSame('through the proxy', $proxied->getBody());
        Http::assertSentCount(2);
    }

    public function test_the_store_proxy_accessor_reads_settings(): void
    {
        $this->assertSame('http://proxy.example.com:3128', $this->makeStore(' http://proxy.example.com:3128 ')->proxy);
        $this->assertNull($this->makeStore(null)->proxy);
        $this->assertNull($this->makeStore('')->proxy);
    }

    public function test_a_product_source_proxy_falls_back_to_its_store(): void
    {
        $store = $this->makeStore('http://proxy.example.com:3128');

        $source = ProductSource::factory()->createOne([
            'store_id' => $store->id,
            'settings' => ['scraper_service' => 'http'],
        ]);
        $this->assertSame('http://proxy.example.com:3128', $source->proxy);

        $own = ProductSource::factory()->createOne([
            'store_id' => $store->id,
            'settings' => ['scraper_service' => 'http', 'proxy' => 'socks5://proxy.example.com:1080'],
        ]);
        $this->assertSame('socks5://proxy.example.com:1080', $own->proxy);
    }
}
