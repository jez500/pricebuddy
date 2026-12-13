<?php

namespace Tests\Unit\Services\Scrapers;

use App\Services\Scrapers\Providers\ProductApiProvider;
use App\Services\Scrapers\Providers\ProductApiScraper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Jez500\WebScraperForLaravel\WebScraperInterface;
use Tests\TestCase;

class ProductApiScraperTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'p-secret-456';

    private const string TARGET = 'https://shop.example.com/item/42';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->fakeHostResolution(['internal.example.com' => ['10.0.0.5']]);
    }

    /**
     * An inline product API provider. `/item/{id}` URLs are supported.
     *
     * @param  array<string, mixed>  $fieldMap
     */
    private function makeProvider(array $fieldMap = []): ProductApiProvider
    {
        return new class($fieldMap) extends ProductApiProvider
        {
            /**
             * @param  array<string, mixed>  $fieldMap
             */
            public function __construct(private array $fieldMap) {}

            public function key(): string
            {
                return 'test_product_api';
            }

            public function label(): string
            {
                return 'Acme';
            }

            public function description(): string
            {
                return 'A product API for tests';
            }

            public function apiKey(): ?string
            {
                return ProductApiScraperTest::key();
            }

            public function requestFor(string $url): ?array
            {
                if (preg_match('~^https://shop\.example\.com/item/(\d+)~', $url, $matches) !== 1
                    && preg_match('~^https://internal\.example\.com/item/(\d+)~', $url, $matches) !== 1) {
                    return null;
                }

                return ['method' => 'GET', 'endpoint' => '/v1/product', 'query' => ['id' => $matches[1]]];
            }

            public function request(): PendingRequest
            {
                return Http::baseUrl('https://api.test')->withToken((string) $this->apiKey());
            }

            public function fieldMap(): array
            {
                return $this->fieldMap !== [] ? $this->fieldMap : [
                    'title' => 'product.name',
                    'price' => 'product.cost',
                    'currency' => 'product.ccy',
                    'image' => ['product.images.0', 'product.image'],
                    'description' => ['product.description', 'product.summary'],
                ];
            }
        };
    }

    public static function key(): string
    {
        return self::KEY;
    }

    private function scrape(ProductApiProvider $provider, string $url = self::TARGET, bool $cache = false): WebScraperInterface
    {
        return $provider->makeScraper()->from($url)->setUseCache($cache)->get();
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function response(array $product = []): array
    {
        return ['product' => [
            'name' => 'Widget',
            'cost' => '19.99',
            'ccy' => 'EUR',
            'image' => 'https://img.example.com/fallback.jpg',
            'summary' => 'A small widget',
            ...$product,
        ]];
    }

    public function test_provider_declares_structured_output(): void
    {
        $provider = $this->makeProvider();

        $this->assertFalse($provider->returnsHtml());
        $this->assertTrue($provider->returnsNumericPrice());
        $this->assertTrue($provider->supportsUrl(self::TARGET));
        $this->assertFalse($provider->supportsUrl('https://shop.example.com/search?q=widget'));
        $this->assertInstanceOf(ProductApiScraper::class, $provider->makeScraper());
    }

    public function test_unsupported_url_sets_an_error_without_a_request(): void
    {
        Http::fake();

        $scraper = $this->scrape($this->makeProvider(), 'https://shop.example.com/search?q=widget');

        Http::assertNothingSent();
        $this->assertSame('', $scraper->getBody());
        $this->assertSame('This scraper provider cannot read this URL', data_get($scraper->getErrors(), '0.message'));
        $this->assertTrue($scraper->getSchemaOrg()->isEmpty());
    }

    public function test_a_private_target_url_is_refused_before_the_request(): void
    {
        Http::fake();

        $scraper = $this->scrape($this->makeProvider(), 'https://internal.example.com/item/42');

        Http::assertNothingSent();
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_request_is_built_from_the_provider(): void
    {
        Http::fake(['api.test/*' => Http::response($this->response())]);

        $scraper = $this->scrape($this->makeProvider());

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame('Widget', $scraper->getJson('product.name')->first());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.test/v1/product?id=42'
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_schema_org_product_is_built_from_the_field_map(): void
    {
        Http::fake(['api.test/*' => Http::response($this->response())]);

        $schema = $this->scrape($this->makeProvider())->getSchemaOrg();

        $this->assertCount(1, $schema);
        $this->assertSame([
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => 'Widget',
            'description' => 'A small widget',
            'image' => 'https://img.example.com/fallback.jpg',
            'offers' => [
                '@type' => 'Offer',
                'price' => '19.99',
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
            ],
        ], $schema->first());
    }

    public function test_the_first_filled_path_of_a_list_wins(): void
    {
        Http::fake(['api.test/*' => Http::response($this->response([
            'images' => ['https://img.example.com/main.jpg'],
            'description' => 'Long text',
        ]))]);

        $schema = $this->scrape($this->makeProvider())->getSchemaOrg()->first();

        $this->assertSame('https://img.example.com/main.jpg', $schema['image']);
        $this->assertSame('Long text', $schema['description']);
    }

    public function test_a_response_without_a_title_has_no_schema_org_product(): void
    {
        Http::fake(['api.test/*' => Http::response($this->response(['name' => '']))]);

        $this->assertTrue($this->scrape($this->makeProvider())->getSchemaOrg()->isEmpty());
    }

    public function test_missing_price_means_out_of_stock_without_a_stock_path(): void
    {
        Http::fake(['api.test/*' => Http::response($this->response(['cost' => null]))]);

        $schema = $this->scrape($this->makeProvider())->getSchemaOrg()->first();

        $this->assertNull($schema['offers']['price']);
        $this->assertSame('https://schema.org/OutOfStock', $schema['offers']['availability']);
    }

    public function test_the_stock_path_decides_when_it_is_set(): void
    {
        $fieldMap = ['title' => 'product.name', 'price' => 'product.cost', 'availability' => 'product.sold_out'];
        Http::fake(['api.test/*' => Http::sequence()
            ->push($this->response(['cost' => null, 'sold_out' => false]))
            ->push($this->response(['sold_out' => true])),
        ]);

        $inStock = $this->scrape($this->makeProvider($fieldMap))->getSchemaOrg()->first();
        $outOfStock = $this->scrape($this->makeProvider($fieldMap))->getSchemaOrg()->first();

        $this->assertSame('https://schema.org/InStock', $inStock['offers']['availability']);
        $this->assertSame('https://schema.org/OutOfStock', $outOfStock['offers']['availability']);
    }

    public function test_successful_responses_are_cached_and_failures_are_not(): void
    {
        Http::fake(['api.test/*' => Http::sequence()
            ->push(['error' => 'busy'], 500)
            ->push($this->response()),
        ]);
        $provider = $this->makeProvider();

        $failed = $this->scrape($provider, cache: true);
        $this->assertSame('', $failed->getBody());
        $this->assertSame(500, data_get($failed->getErrors(), '0.code'));

        $ok = $this->scrape($provider, cache: true);
        $this->assertSame([], $ok->getErrors());

        // Same product, other tracking params: the cached answer is used.
        $cached = $this->scrape($provider, self::TARGET.'?ref=mail', cache: true);
        $this->assertSame([], $cached->getErrors());
        $this->assertSame('Widget', $cached->getSchemaOrg()->first()['name']);
        Http::assertSentCount(2);

        $scraper = $provider->makeScraper()->from(self::TARGET);
        $this->assertInstanceOf(ProductApiScraper::class, $scraper);
        $this->assertStringNotContainsString(self::KEY, (string) $scraper->requestCacheKey());
    }

    public function test_redirects_are_not_followed(): void
    {
        Http::fake(['api.test/*' => Http::response('', 302, ['Location' => 'http://10.0.0.5/'])]);

        $scraper = $this->scrape($this->makeProvider());

        Http::assertSentCount(1);
        $this->assertSame('', $scraper->getBody());
        $this->assertSame(302, data_get($scraper->getErrors(), '0.code'));
    }

    public function test_errors_hide_the_key(): void
    {
        Http::fake(['api.test/*' => Http::response(['error' => 'bad key '.self::KEY], 401)]);

        $error = data_get($this->scrape($this->makeProvider())->getErrors(), '0.message');

        $this->assertIsString($error);
        $this->assertStringContainsString('Acme', $error);
        $this->assertStringNotContainsString(self::KEY, $error);
    }

    public function test_a_connection_failure_is_a_readable_error(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out for '.self::KEY));

        $scraper = $this->scrape($this->makeProvider());

        $this->assertSame('', $scraper->getBody());
        $error = (string) data_get($scraper->getErrors(), '0.message');
        $this->assertStringContainsString('Operation timed out', $error);
        $this->assertStringNotContainsString(self::KEY, $error);
    }

    public function test_a_response_that_is_not_json_is_an_error(): void
    {
        Http::fake(['api.test/*' => Http::response('<html>oops</html>')]);

        $scraper = $this->scrape($this->makeProvider());

        $this->assertSame('', $scraper->getBody());
        $this->assertSame('Acme API response is not JSON', data_get($scraper->getErrors(), '0.message'));
    }
}
