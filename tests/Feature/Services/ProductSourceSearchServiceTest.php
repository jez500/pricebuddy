<?php

namespace Tests\Feature\Services;

use App\Enums\ProductSourceType;
use App\Models\ProductSource;
use App\Models\Store;
use App\Services\ProductSourceSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperFake;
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
    private function fakeSearchPage(string $html): void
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
        WebScraper::shouldReceive('make')->andReturn($fake);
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
}
