<?php

namespace Tests\Feature\Services;

use App\Enums\ProductSourceType;
use App\Enums\ScraperService;
use App\Models\ProductSource;
use App\Models\Store;
use App\Services\ProductSourceSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Jez500\WebScraperForLaravel\WebScraperFake;
use Mockery;
use Tests\TestCase;

class ProductSourceSearchServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fake the search-result page scrape and the per-item scrapers.
     *
     * make() returns a fake whose body is the full results page; http() returns
     * a fresh fake each call so each item's HTML can be re-parsed offline.
     *
     * AbstractWebScraper::from() clones the scraper and clears its body, so the
     * list fake overrides from() to keep the results page body.
     */
    private function makeBodyFake(string $html): WebScraperFake
    {
        $fake = new class extends WebScraperFake
        {
            public function from(string $url): self
            {
                $this->setUrl($url);

                return $this;
            }
        };
        $fake->setBody($html);

        return $fake;
    }

    private function fakeSearchPage(string $html): void
    {
        WebScraper::shouldReceive('make')->andReturn($this->makeBodyFake($html));
        WebScraper::shouldReceive('http')->andReturnUsing(fn () => new WebScraperFake);
    }

    public function test_product_url_honors_prepend_for_relative_urls()
    {
        $this->fakeSearchPage(
            '<div class="product-item">'
            .'<h2 class="title">Laptop</h2>'
            .'<a class="product-link" href="/de/product/96343-some-product">link</a>'
            .'</div>'
        );

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => [
                    'type' => 'selector',
                    'value' => 'a.product-link|href',
                    'prepend' => 'https://example.com',
                ],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertCount(1, $results);
        $this->assertSame('https://example.com/de/product/96343-some-product', $results->first()['url']);
    }

    public function test_replaces_search_term_placeholder_in_url()
    {
        $source = ProductSource::factory()->make([
            'search_url' => 'https://example.com/search?q=:search_term',
        ]);

        $service = ProductSourceSearchService::new($source);
        $url = $service->buildSearchUrl('laptop');

        $this->assertSame('https://example.com/search?q=laptop', $url);
    }

    public function test_url_encodes_the_search_term()
    {
        $source = ProductSource::factory()->make([
            'search_url' => 'https://example.com/search?q=:search_term',
        ]);

        $service = ProductSourceSearchService::new($source);
        $url = $service->buildSearchUrl('gaming laptop');

        $this->assertSame('https://example.com/search?q=gaming+laptop', $url);
    }

    public function test_product_url_honors_append()
    {
        $this->fakeSearchPage(
            '<div class="product-item">'
            .'<h2 class="title">Laptop</h2>'
            .'<a class="product-link" href="https://example.com/p/42">link</a>'
            .'</div>'
        );

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => [
                    'type' => 'selector',
                    'value' => 'a.product-link|href',
                    'append' => '?ref=pricebuddy',
                ],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertSame('https://example.com/p/42?ref=pricebuddy', $results->first()['url']);
    }

    public function test_product_title_honors_prepend_and_append()
    {
        $this->fakeSearchPage(
            '<div class="product-item">'
            .'<h2 class="title">Laptop</h2>'
            .'<a class="product-link" href="https://example.com/p/42">link</a>'
            .'</div>'
        );

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => [
                    'type' => 'selector',
                    'value' => 'h2.title',
                    'prepend' => '[Deal] ',
                    'append' => ' (Sale)',
                ],
                'product_url' => ['type' => 'selector', 'value' => 'a.product-link|href'],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertSame('[Deal] Laptop (Sale)', $results->first()['title']);
    }

    public function test_drops_item_when_url_selector_misses_despite_prepend()
    {
        // Item has a title but NO matching product link.
        $this->fakeSearchPage(
            '<div class="product-item">'
            .'<h2 class="title">Laptop</h2>'
            .'</div>'
        );

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => [
                    'type' => 'selector',
                    'value' => 'a.product-link|href',
                    'prepend' => 'https://example.com',
                ],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertCount(0, $results);
    }

    public function test_product_url_url_decode_combined_with_prepend()
    {
        $this->fakeSearchPage(
            '<div class="product-item">'
            .'<h2 class="title">Laptop</h2>'
            .'<a class="product-link" href="/de%2Fproduct%2F96343">link</a>'
            .'</div>'
        );

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => [
                    'type' => 'selector',
                    'value' => 'a.product-link|href',
                    'prepend' => 'https://example.com',
                    'url_decode' => true,
                ],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertSame('https://example.com/de/product/96343', $results->first()['url']);
    }

    public function test_debug_data_fetches_the_search_page_once(): void
    {
        WebScraper::shouldReceive('make')->once()->andReturn($this->makeBodyFake(
            '<div class="product-item"><h2 class="title">Laptop</h2><a class="product-link" href="https://example.com/p/1">link</a></div>'
        ));
        WebScraper::shouldReceive('http')->andReturnUsing(fn () => new WebScraperFake);

        $source = ProductSource::factory()->create([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => ['type' => 'selector', 'value' => 'a.product-link|href'],
            ],
        ]);

        $debug = $source->searchDebugData('laptop');

        $this->assertStringContainsString('product-item', (string) $debug['html']);
        $this->assertSame('https://example.com/p/1', $debug['items'][0]['url'] ?? null);
    }

    public function test_a_failed_search_page_is_not_reused_or_cached(): void
    {
        $failed = $this->makeBodyFake('');
        $failed->addError(['message' => 'Service unavailable', 'code' => 503]);

        WebScraper::shouldReceive('make')->times(3)->andReturn($failed);
        WebScraper::shouldReceive('http')->andReturnUsing(fn () => new WebScraperFake);

        $source = ProductSource::factory()->create([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => 'h2.title'],
                'product_url' => ['type' => 'selector', 'value' => 'a.product-link|href'],
            ],
        ]);

        // getHtml() fails, so search() fetches again and logs the error, rather than
        // reading the failed page.
        $debug = $source->searchDebugData('laptop');

        $this->assertSame('', $debug['html']);
        $this->assertSame([], $debug['items']);

        // The failed page was not cached, so a new request fetches again.
        ProductSourceSearchService::new($source)->getHtml('laptop');
    }

    public function test_api_scraper_receives_configured_endpoint(): void
    {
        config()->set('price_buddy.scraper_api_url', 'http://custom-scraper:3001');

        $apiScraper = Mockery::mock(WebScraperApi::class);
        $apiScraper->shouldReceive('from')->andReturnSelf();
        $apiScraper->shouldReceive('setUseCache')->andReturnSelf();
        $apiScraper->shouldReceive('setOptions')->andReturnSelf();
        $apiScraper->shouldReceive('setScraperApiBaseUrl')->with('http://custom-scraper:3001')->once();
        $apiScraper->shouldReceive('get')->andReturnSelf();
        $apiScraper->shouldReceive('getErrors')->andReturn([]);
        $apiScraper->shouldReceive('getBody')->andReturn('<div class="product-item"></div>');

        WebScraper::shouldReceive('make')->with(ScraperService::Api->value)->andReturn($apiScraper);
        WebScraper::shouldReceive('http')->andReturnUsing(fn () => new WebScraperFake);

        $source = ProductSource::factory()->make([
            'settings' => ['scraper_service' => ScraperService::Api->value],
            'search_url' => 'https://example.com/search?q=:search_term',
            'extraction_strategy' => [],
        ]);

        $service = ProductSourceSearchService::new($source);
        $service->makeScraper('laptop');
    }

    public function test_non_api_scraper_unchanged(): void
    {
        $httpScraper = Mockery::mock(WebScraperFake::class);
        $httpScraper->shouldReceive('from')->andReturnSelf();
        $httpScraper->shouldReceive('setUseCache')->andReturnSelf();
        $httpScraper->shouldReceive('setOptions')->andReturnSelf();
        $httpScraper->shouldReceive('get')->andReturnSelf();
        $httpScraper->shouldReceive('getErrors')->andReturn([]);
        $httpScraper->shouldReceive('getBody')->andReturn('<div class="product-item"></div>');

        WebScraper::shouldReceive('make')->with(ScraperService::Http->value)->andReturn($httpScraper);

        $source = ProductSource::factory()->make([
            'settings' => ['scraper_service' => ScraperService::Http->value],
            'search_url' => 'https://example.com/search?q=:search_term',
            'extraction_strategy' => [],
        ]);

        $service = ProductSourceSearchService::new($source);
        $result = $service->makeScraper('laptop');

        $this->assertSame($httpScraper, $result);
    }

    public function test_make_scraper_passes_source_scraper_options()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(new WebScraperFake);

        $source = ProductSource::factory()->dealsSite()->make([
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => "sleep=6000\ndevice=Desktop Firefox",
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame(['sleep' => '6000', 'device' => 'Desktop Firefox'], $scraper->getOptions());
        $this->assertArrayNotHasKey('Cookie', $scraper->buildHeaders());
    }

    public function test_make_scraper_falls_back_to_store_options_and_cookies_for_online_store()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(new WebScraperFake);

        $store = Store::factory()->create([
            'cookies' => 'branch=melbourne',
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => "sleep=6000\ndevice=Desktop Firefox",
            ],
        ]);

        $source = ProductSource::factory()->create([
            'type' => ProductSourceType::OnlineStore,
            'store_id' => $store->getKey(),
            'settings' => [
                'scraper_service' => 'api',
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame(['sleep' => '6000', 'device' => 'Desktop Firefox'], $scraper->getOptions());
        $this->assertSame('branch=melbourne', $scraper->buildHeaders()['Cookie'] ?? null);
    }

    public function test_make_scraper_lets_source_options_override_store_options()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(new WebScraperFake);

        $store = Store::factory()->create([
            'cookies' => 'branch=sydney',
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => "sleep=6000\ndevice=Desktop Firefox",
            ],
        ]);

        $source = ProductSource::factory()->create([
            'type' => ProductSourceType::OnlineStore,
            'store_id' => $store->getKey(),
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => 'sleep=2000',
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame(['sleep' => '2000', 'device' => 'Desktop Firefox'], $scraper->getOptions());
        $this->assertSame('branch=sydney', $scraper->buildHeaders()['Cookie'] ?? null);
    }

    public function test_make_scraper_does_not_inherit_store_settings_for_deals_site()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(new WebScraperFake);

        $store = Store::factory()->create([
            'cookies' => 'branch=perth',
            'settings' => [
                'scraper_service_settings' => 'sleep=6000',
            ],
        ]);

        $source = ProductSource::factory()->dealsSite()->make([
            'store_id' => $store->getKey(),
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => 'timeout=3000',
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame(['timeout' => '3000'], $scraper->getOptions());
        $this->assertArrayNotHasKey('Cookie', $scraper->buildHeaders());
    }

    public function test_make_scraper_handles_online_store_without_linked_store()
    {
        WebScraper::shouldReceive('make')
            ->with('http')
            ->andReturn(new WebScraperFake);

        $source = ProductSource::factory()->make([
            'type' => ProductSourceType::OnlineStore,
            'store_id' => null,
            'settings' => [
                'scraper_service' => 'http',
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame([], $scraper->getOptions());
        $this->assertArrayNotHasKey('Cookie', $scraper->buildHeaders());
    }

    public function test_make_scraper_strips_reserved_url_option_and_disables_scraper_cache()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(new WebScraperFake);

        $store = Store::factory()->create([
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => "url=http://10.0.0.1/\ndevice=Desktop Firefox",
            ],
        ]);

        $source = ProductSource::factory()->create([
            'type' => ProductSourceType::OnlineStore,
            'store_id' => $store->getKey(),
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => "URL=http://127.0.0.1/\nsleep=6000",
            ],
        ]);

        $scraper = ProductSourceSearchService::new($source)->makeScraper('laptop');

        $this->assertSame(['device' => 'Desktop Firefox', 'sleep' => '6000'], $scraper->getOptions());
        $this->assertArrayNotHasKey('url', $scraper->getOptions());
        $this->assertArrayNotHasKey('URL', $scraper->getOptions());
        $this->assertFalse($scraper->getUseCache());
    }

    public function test_get_html_invalidates_cache_when_store_cookies_or_options_change()
    {
        WebScraper::shouldReceive('make')
            ->with('api')
            ->andReturn(
                $this->makeBodyFake('<html>branch-melbourne</html>'),
                $this->makeBodyFake('<html>branch-sydney</html>'),
                $this->makeBodyFake('<html>sleep-6000</html>'),
            );

        $store = Store::factory()->create([
            'cookies' => 'branch=melbourne',
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => 'sleep=2000',
            ],
        ]);

        $source = ProductSource::factory()->create([
            'type' => ProductSourceType::OnlineStore,
            'store_id' => $store->getKey(),
            'settings' => [
                'scraper_service' => 'api',
            ],
        ]);

        $this->assertSame('<html>branch-melbourne</html>', ProductSourceSearchService::new($source)->getHtml('laptop'));

        $store->update(['cookies' => 'branch=sydney']);
        $source->refresh();

        $this->assertSame('<html>branch-sydney</html>', ProductSourceSearchService::new($source)->getHtml('laptop'));

        $store->update([
            'settings' => [
                'scraper_service' => 'api',
                'scraper_service_settings' => 'sleep=6000',
            ],
        ]);
        $source->refresh();

        $this->assertSame('<html>sleep-6000</html>', ProductSourceSearchService::new($source)->getHtml('laptop'));
    }
}
