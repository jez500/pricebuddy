<?php

namespace Tests\Feature\Services;

use App\Enums\ScraperService;
use App\Models\Url;
use App\Models\User;
use App\Services\AutoCreateStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Many stores refuse a plain HTTP request, or send a page with no price in it. The
 * browser is tried for those, and the new store is saved with the service that worked.
 */
class AutoCreateStoreBrowserFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected const string PRODUCT_URL = 'https://shop.example.com/drill';

    protected const string PRODUCT_PAGE = '<html><head><title>Drill</title><script type="application/ld+json">'
        .'{"@context":"https://schema.org","@type":"Product","name":"Drill","offers":{"@type":"Offer","price":"98.50","priceCurrency":"USD"}}</script></head></html>';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('price_buddy.allow_private_scrape_hosts', true);
        config()->set('price_buddy.scraper_api_url', 'http://browser:3000');
        Http::preventStrayRequests();
    }

    public function test_a_store_that_refuses_plain_http_is_created_with_the_browser_service(): void
    {
        $this->fakeStore(Http::response('Forbidden', 403), self::PRODUCT_PAGE);

        $url = Url::createFromUrl(self::PRODUCT_URL, userId: User::factory()->create()->getKey());

        $this->assertInstanceOf(Url::class, $url);
        $this->assertSame(ScraperService::Api->value, $url->store->scraper_service);
        $this->assertSame(98.5, (float) $url->prices()->firstOrFail()->price);
    }

    public function test_a_store_whose_plain_page_has_no_price_is_created_with_the_browser_service(): void
    {
        $this->fakeStore(Http::response('<html><head><title>Drill</title></head><body><div id="app"></div></body></html>'), self::PRODUCT_PAGE);

        $this->assertSame(ScraperService::Api->value, AutoCreateStore::createStoreFromUrl(self::PRODUCT_URL)?->scraper_service);
    }

    public function test_a_store_that_plain_http_can_read_does_not_use_the_browser(): void
    {
        $this->fakeStore(Http::response(self::PRODUCT_PAGE), self::PRODUCT_PAGE);

        $this->assertSame(ScraperService::Http->value, AutoCreateStore::createStoreFromUrl(self::PRODUCT_URL)?->scraper_service);
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'http://browser:3000'));
    }

    public function test_no_store_is_created_when_the_browser_finds_no_price_either(): void
    {
        $this->fakeStore(Http::response('Forbidden', 403), '<html><head><title>Just a moment...</title></head></html>');

        $this->assertFalse(AutoCreateStore::canAutoCreateFromUrl(self::PRODUCT_URL));
        $this->assertNull(AutoCreateStore::createStoreFromUrl(self::PRODUCT_URL));
        $this->assertDatabaseCount('stores', 0);
    }

    public function test_the_browser_is_not_sent_to_a_store_that_redirects_to_a_private_address(): void
    {
        config()->set('price_buddy.allow_private_scrape_hosts', false);
        // The guard looks up the host, so this one is a public address.
        Http::fake(['http://93.184.215.14/*' => Http::response('', 302, ['Location' => 'http://10.0.0.1/admin'])]);

        $this->assertFalse(AutoCreateStore::canAutoCreateFromUrl('http://93.184.215.14/drill'));
        Http::assertSentCount(1);
    }

    /**
     * @param  mixed  $plain  the answer to a plain HTTP request
     * @param  string  $rendered  the page that the browser reads
     */
    protected function fakeStore(mixed $plain, string $rendered): void
    {
        Http::fake([
            'http://browser:3000/api/article*' => Http::response(['url' => self::PRODUCT_URL, 'fullContent' => $rendered]),
            'shop.example.com/*' => $plain,
        ]);
    }
}
