<?php

namespace Tests\Feature\Services;

use App\Models\Store;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A store can read its pages through another address, for example a small
 * service that calls the store's API. The product keeps the store's own URL.
 */
class ScrapeUrlFetchUrlTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected const string PRODUCT_URL = 'https://it.aliexpress.com/item/1005003378019857.html';

    protected const string PRODUCT_PAGE = '<html><head><meta property="og:title" content="Mini PC"><meta property="og:price:amount" content="108.69"></head></html>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('cache:clear');
        Store::query()->delete();
    }

    protected function makeStore(?string $template): Store
    {
        return Store::factory()->createOne([
            'domains' => [['domain' => 'it.aliexpress.com']],
            'settings' => [
                'scraper_service' => 'http',
                'scraper_service_settings' => '',
                'fetch_url_template' => $template,
            ],
        ]);
    }

    public function test_the_page_is_read_from_the_template_address(): void
    {
        $this->makeStore('https://api.example.com/get-product?url={url}');
        Http::fake(['api.example.com/*' => Http::response(self::PRODUCT_PAGE), '*' => Http::response('', 404)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->scrape();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.example.com/get-product?url='.rawurlencode(self::PRODUCT_URL));
        $this->assertSame('Mini PC', $result['title']);
        $this->assertSame('108.69', $result['price']);
    }

    public function test_without_a_template_the_product_url_is_read(): void
    {
        $this->makeStore(null);
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->scrape();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::PRODUCT_URL);
    }

    public function test_the_browser_scraper_does_not_read_a_listed_private_host(): void
    {
        // The browser follows redirects without PriceBuddy checking them, so a listed
        // host could send it on to a private host that is not listed.
        config()->set('price_buddy.allowed_private_scrape_hosts', ['192.168.1.20:5005']);
        $store = $this->makeStore('http://192.168.1.20:5005/get-product?url={url}');
        $store->update(['settings' => array_merge($store->settings, ['scraper_service' => 'api'])]);
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape();

        Http::assertNothingSent();
        $this->assertEmpty($result['price'] ?? null);
    }

    public function test_a_private_template_host_is_refused_by_default(): void
    {
        $this->makeStore('http://192.168.1.20:5005/get-product?url={url}');
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->scrape();

        Http::assertNothingSent();
        $this->assertSame('URL points to an internal or reserved host', data_get($result, 'errors.0.message'));
    }

    public function test_a_private_template_host_is_read_when_it_is_in_the_allowed_list(): void
    {
        config()->set('price_buddy.allowed_private_scrape_hosts', ['192.168.1.20:5005']);
        $this->makeStore('http://192.168.1.20:5005/get-product?url={url}');
        Http::fake(['*' => Http::response(self::PRODUCT_PAGE)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->scrape();

        Http::assertSentCount(1);
        $this->assertSame('Mini PC', $result['title']);
    }
}
