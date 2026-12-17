<?php

namespace Tests\Feature\Services;

use App\Models\ProductSource;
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

    public function test_reads_the_link_from_each_result_container(): void
    {
        $this->fakeSearchPage(<<<'HTML'
            <a class="itemCard--abc123" href="/produkt/exempel-produkt">
                <div class="itemTitle--xyz789">Exempel Produkt</div>
            </a>
            <div class="itemCard--missing">
                <a class="itemTitle--missing" href="/unrelated">Not a product</a>
            </div>
            <a class="itemCard--def456" href="/produkt/another">
                <div class="itemTitle--abc123">Another</div>
            </a>
            HTML);

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '![class^="itemCard--"]'],
                'product_title' => ['type' => 'selector', 'value' => '[class^="itemTitle--"]'],
                'product_url' => ['type' => 'selector', 'value' => '|href', 'prepend' => 'https://example.com'],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('produkt');

        $this->assertSame([
            'Exempel Produkt' => 'https://example.com/produkt/exempel-produkt',
            'Another' => 'https://example.com/produkt/another',
        ], $results->pluck('url', 'title')->all());
    }

    public function test_distinguishes_container_attributes_from_matching_descendants(): void
    {
        $this->fakeSearchPage(<<<'HTML'
            <div class="product-item" data-title="Laptop" data-url="/category">
                <div data-title="Details" data-url="/laptop"></div>
            </div>
            HTML);

        $source = ProductSource::factory()->make([
            'extraction_strategy' => [
                'list_container' => ['type' => 'selector', 'value' => '!.product-item'],
                'product_title' => ['type' => 'selector', 'value' => '|data-title'],
                'product_url' => ['type' => 'selector', 'value' => 'div|data-url'],
            ],
        ]);

        $results = ProductSourceSearchService::new($source)->search('laptop');

        $this->assertSame(['Laptop' => '/laptop'], $results->pluck('url', 'title')->all());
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
}
