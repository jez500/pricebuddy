<?php

namespace Tests\Feature\Services;

use App\Enums\ScraperService;
use App\Models\ProductSource;
use App\Models\Store;
use App\Services\ScrapeUrl;
use App\Services\Scrapers\Utf8WebScraperHttp;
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
        // With a proxy the proxy resolves the host, so the request is not
        // pinned to the address the guard checked.
        $this->assertArrayNotHasKey('curl', $options);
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
        Http::fake(function (Request $request, array $requestOptions) {
            return Http::response(isset($requestOptions['proxy']) ? 'through the proxy' : 'direct');
        });

        $direct = WebScraper::http()->from('https://shop.example.com/product')->get();
        $proxied = WebScraper::http()->from('https://shop.example.com/product')->setProxy('http://proxy.example.com:3128')->get();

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
