<?php

namespace Tests\Unit\Services;

use ReflectionMethod;
use App\Enums\StockStatus;
use App\Models\Store;
use App\Models\User;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Traits\ScraperTrait;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

class ScrapeUrlTest extends TestCase
{
    use RefreshDatabase;
    use ScraperTrait;

    const TEST_URL = 'https://example.com/product';

    protected User $user;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('cache:clear');

        Store::query()->delete();

        $this->store = Store::factory()->createOne([
            'domains' => [['domain' => parse_url(self::TEST_URL, PHP_URL_HOST)]],
        ]);

        $this->user = User::factory()->create();
    }

    public function test_scrape_returns_correct_data()
    {
        $url = self::TEST_URL;
        $scrapeData = [
            'title' => 'Example Title',
            'price' => '100',
            'image' => 'https://example.com/image.png',
        ];

        $this->mockScrape($scrapeData['price'], $scrapeData['title'], $scrapeData['image']);

        $scrapeUrl = ScrapeUrl::new($url);
        $result = $scrapeUrl->scrape();

        $this->assertEquals($scrapeData['title'], $result['title']);
        $this->assertEquals($scrapeData['price'], $result['price']);
        $this->assertEquals($scrapeData['image'], $result['image']);
    }

    public function test_scrape_logs_error_on_missing_required_fields()
    {
        Log::shouldReceive('channel')->once()->andReturn(logger());
        Log::shouldReceive('withContext')->once()->andReturn(logger());
        Log::shouldReceive('error')->once();

        $this->mockScrape('invalid', 'invalid');

        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);

        $result = $scrapeUrl->scrape();

        $this->assertEmpty($result['title']);
        $this->assertEmpty($result['price']);
    }

    public function test_scrape_requires_store()
    {
        LogMessage::query()->delete();

        $scrapeUrl = ScrapeUrl::new('http://not-a-store.local');
        $result = $scrapeUrl->scrape();

        $this->assertEmpty($result);

        $this->assertSame(1, LogMessage::where('message', 'No store found for URL')->count());
    }

    public function test_scrape_retries_on_failure()
    {
        LogMessage::query()->delete();

        $this->mockScrape('invalid', 'invalid');

        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $result = $scrapeUrl->scrape();

        $this->assertEmpty($result['title']);
        $this->assertEmpty($result['price']);

        $this->assertSame(1, LogMessage::where('message', 'Error scraping URL 3 times')->count());
    }

    /**
     * A failed scrape logs the start of the page, enough to see a captcha or a
     * block page. A whole page can be over 1 MB, and the log keeps it for days.
     */
    public function test_failed_scrape_logs_only_the_start_of_the_page()
    {
        LogMessage::query()->delete();

        $html = '<html><head><title>Blocked</title></head><body>'.str_repeat('x', 50_000).'</body></html>';
        Http::fake(['*' => Http::response($html)]);

        ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape();

        $log = LogMessage::query()->where('message', 'Error scraping URL 1 times')->sole();
        $logged = data_get($log->context, 'scraped_html');

        $this->assertStringStartsWith('<html><head><title>Blocked</title>', $logged);
        $this->assertLessThanOrEqual(ScrapeUrl::LOGGED_HTML_LENGTH + 100, mb_strlen($logged));
        $this->assertStringContainsString('characters not logged', $logged);
    }

    public function test_get_store_returns_correct_store()
    {
        $this->mockScrape(10, 'title');

        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $result = $scrapeUrl->getStore();

        $this->assertEquals($this->store->id, $result->id);
    }

    public function test_scrape_option_returns_correct_value()
    {
        $this->mockScrape('$10.00', 'Example Title');

        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $result = $scrapeUrl->scrape();

        $this->assertEquals('Example Title', $result['title']);
        $this->assertEquals('$10.00', $result['price']);
    }

    public static function regexDelimiterCases(): array
    {
        return [
            'bare alphanumeric start is wrapped' => ['https?://schema.org/(\w+)', '#https?://schema.org/(\w+)#'],
            'bare backslash start is wrapped' => ['\d+', '#\d+#'],
            'slash-delimited passes through' => ['/foo/', '/foo/'],
            'slash-delimited with flags passes through' => ['/foo/i', '/foo/i'],
            'hash-delimited passes through' => ['#https?://schema.org/(\w+)#', '#https?://schema.org/(\w+)#'],
            'tilde-delimited passes through' => ['~foo~', '~foo~'],
            'pattern containing # picks the next available delimiter' => ['fragment#section', '~fragment#section~'],
            'empty string is returned unchanged' => ['', ''],
            'dollar-anchored bare pattern is wrapped, not treated as delimited' => ['$([0-9.]+)', '#$([0-9.]+)#'],
            'single delimiter with no closing delimiter is wrapped' => ['/foo', '#/foo#'],
            'paired parens delimiter passes through' => ['(\d+)', '(\d+)'],
            'paired braces delimiter passes through' => ['{\d+}', '{\d+}'],
            'bare char class with quantifier is wrapped' => ['[0-9]+', '#[0-9]+#'],
        ];
    }

    /**
     * @dataProvider regexDelimiterCases
     */
    public function test_ensure_regex_delimiters(string $input, string $expected)
    {
        $this->assertSame($expected, ScrapeUrl::ensureRegexDelimiters($input));
    }

    public function test_scrape_regex_strategy_accepts_bare_pattern()
    {
        // Store strategies historically saved availability as a bare regex
        // (no delimiters), e.g. `https?://schema.org/(\w+)`. Without the fix,
        // preg_match_all warns "Delimiter must not be alphanumeric" and the
        // availability is silently null. This regression-tests that.
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'meta[property=og:title]|content'],
                'price' => ['type' => 'selector', 'value' => 'meta[property=og:price:amount]|content'],
                'image' => ['type' => 'selector', 'value' => 'meta[property=og:image]|content'],
                'availability' => ['type' => 'regex', 'value' => 'https?://schema.org/(\w+)'],
            ],
        ]);

        $this->mockScrape('$10.00', 'Example Title', 'https://example.com/x.png', 'http://schema.org/OutOfStock');

        $result = ScrapeUrl::new(self::TEST_URL)->scrape();

        $this->assertSame('OutOfStock', $result['availability']);
    }

    public function test_scrape_skips_strategy_entry_with_null_type()
    {
        // Real-world: a seeded store can have a strategy slot (e.g. availability)
        // with the match table populated but `type` left null. Before the guard,
        // this raised a TypeError in getMethodFromType and the whole scrape — for
        // every field, not just availability — bailed with a 500.
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'meta[property=og:title]|content'],
                'price' => ['type' => 'selector', 'value' => 'meta[property=og:price:amount]|content'],
                'image' => ['type' => 'selector', 'value' => 'meta[property=og:image]|content'],
                'availability' => [
                    'type' => null,
                    'value' => null,
                    'match' => ['default' => 'in_stock'],
                ],
            ],
        ]);

        $this->mockScrape('$10.00', 'Example Title', 'https://example.com/x.png');

        $result = ScrapeUrl::new(self::TEST_URL)->scrape();

        // Other fields scrape normally; availability is skipped (null).
        $this->assertSame('Example Title', $result['title']);
        $this->assertSame('$10.00', $result['price']);
        $this->assertNull($result['availability']);
    }

    public function test_scrape_regex_strategy_with_null_value_does_not_throw()
    {
        // A regex strategy slot can have its `type` set but `value` left null.
        // ensureRegexDelimiters() is typed `string`, so passing the null value
        // straight through the Regex match arm raised an uncaught TypeError and
        // failed the whole scrape. The arm now guards on is_string().
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'meta[property=og:title]|content'],
                'price' => ['type' => 'selector', 'value' => 'meta[property=og:price:amount]|content'],
                'image' => ['type' => 'selector', 'value' => 'meta[property=og:image]|content'],
                'availability' => ['type' => 'regex', 'value' => null],
            ],
        ]);

        $this->mockScrape('$10.00', 'Example Title', 'https://example.com/x.png');

        $result = ScrapeUrl::new(self::TEST_URL)->scrape();

        $this->assertSame('Example Title', $result['title']);
        $this->assertSame('$10.00', $result['price']);
        $this->assertNull($result['availability']);
    }

    public function test_scrape_schema_org()
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'schema_org', 'value' => null],
                'price' => ['type' => 'schema_org', 'value' => null],
                'image' => ['type' => 'schema_org', 'value' => null],
            ],
        ]);

        $this->mockScrapeSchema('49.99', 'Schema Title', 'https://example.com/schema.jpg');

        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $result = $scrapeUrl->scrape();

        $this->assertEquals('Schema Title', $result['title']);
        $this->assertEquals('49.99', $result['price']);
        $this->assertEquals('https://example.com/schema.jpg', $result['image']);
    }

    public function test_soft_404_pages_drop_banner_prices_and_mark_discontinued()
    {
        $this->store->update([
            'settings' => ['scraper_service' => 'http'],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'regex', 'value' => '\$([0-9]+(?:\.[0-9]{2})?)'],
                'image' => ['type' => 'selector', 'value' => 'img|src'],
            ],
        ]);

        // Soft 404: real title/body markers, but a shipping-threshold dollar amount
        // that a naive price regex would happily scrape.
        Http::fake([
            '*' => Http::response(<<<'HTML'
<!DOCTYPE html>
<html>
<head>
    <title>404 Not Found</title>
    <link rel="canonical" href="https://example.com/404">
</head>
<body class="template-404">
    <p>Orders Over $899!</p>
    <p>Sorry, the page you were looking for does not exist.</p>
</body>
</html>
HTML),
        ]);

        $result = ScrapeUrl::new(self::TEST_URL)->scrape();

        $this->assertNull($result['price'] ?? null);
        $this->assertSame('https://schema.org/Discontinued', $result['availability'] ?? null);
    }

    public function test_hard_404_page_is_still_parsed_for_the_soft_404_check()
    {
        $this->store->update([
            'scrape_strategy' => ['title' => ['type' => 'selector', 'value' => 'title']],
        ]);

        Http::fake(['*' => Http::response('<html><head><title>404 Not Found</title></head></html>', 404)]);

        $result = ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape();

        $this->assertTrue($result[ScrapeUrl::NOT_FOUND_KEY] ?? false);
        $this->assertArrayNotHasKey(ScrapeUrl::SCRAPE_FAILED_KEY, $result);
    }

    /**
     * Block and captcha pages that a store can send with status 200. The browser
     * scraper also returns them without the store's error status.
     *
     * @return array<string, array{string}>
     */
    public static function blockedPageCases(): array
    {
        return [
            'cloudflare block' => ['<html><head><title>Attention Required! | Cloudflare</title></head><body><h1>Sorry, you have been blocked</h1></body></html>'],
            'cloudflare challenge' => ['<html><head><title>Just a moment...</title></head><body></body></html>'],
            'cloudflare error details' => ['<html><head><title>Example Store</title></head><body><div id="cf-error-details">Access denied</div></body></html>'],
            'amazon captcha' => ['<html><head><title>Amazon.com</title></head><body><form action="/errors/validateCaptcha">Type the characters</form></body></html>'],
            'amazon robot check' => ['<html><head><title>Robot Check</title></head><body></body></html>'],
            'access denied' => ['<html><head><title>Access Denied</title></head><body>You don\'t have permission</body></html>'],
            'datadome captcha' => ['<html><head><title>example.com</title></head><body><iframe src="https://geo.captcha-delivery.com/captcha/"></iframe></body></html>'],
            'perimeterx captcha' => ['<html><head><title>Access to this page has been denied</title></head><body><div id="px-captcha"></div></body></html>'],
        ];
    }

    /**
     * A block page says nothing about the product. With "missing price means out of
     * stock" on, it would read as out of stock, and the next good scrape would send
     * a false "back in stock" alert.
     */
    #[DataProvider('blockedPageCases')]
    public function test_a_block_page_is_a_failed_scrape(string $html)
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => array_merge($this->store->settings ?? [], ['missing_price_out_of_stock' => true]),
        ]);

        Http::fake(['*' => Http::response($html)]);

        $result = ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape();

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY] ?? false);
        $this->assertTrue($result[ScrapeUrl::BLOCKED_PAGE_KEY] ?? false);
        $this->assertFalse(ScrapeUrl::hasStockResult($result, $this->store->fresh()->scrape_strategy->availability ?? null));
    }

    /**
     * Cloudflare adds its challenge script to normal pages too, and a product can
     * have a block-page phrase in its name.
     */
    public function test_a_product_page_is_not_a_block_page()
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
        ]);

        Http::fake(['*' => Http::sequence()
            ->push('<html><head><title>Example product</title><script src="/cdn-cgi/challenge-platform/scripts/jsd/main.js"></script></head><body><span class="price">$25</span></body></html>')
            ->push('<html><head><title>Access Denied (Blu-ray) | Example Store</title></head><body><span class="price">$15</span></body></html>'),
        ]);

        foreach (['$25', '$15'] as $price) {
            $result = ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape(['use_cache' => false]);

            $this->assertArrayNotHasKey(ScrapeUrl::SCRAPE_FAILED_KEY, $result);
            $this->assertArrayNotHasKey(ScrapeUrl::BLOCKED_PAGE_KEY, $result);
            $this->assertSame($price, $result['price']);
        }
    }

    /**
     * @return array<string, array{0: string, 1: ?string, 2: string}>
     */
    public static function scrapedImageCases(): array
    {
        return [
            'root relative' => ['/images/a.jpg', null, 'https://example.com/images/a.jpg'],
            'path relative' => ['img/a.jpg', null, 'https://example.com/shop/img/a.jpg'],
            'protocol relative' => ['//cdn.example.net/a.jpg', null, '//cdn.example.net/a.jpg'],
            'absolute' => ['https://cdn.example.net/a.jpg', null, 'https://cdn.example.net/a.jpg'],
            'prepended app path' => ['https://cdn.example.net/a.jpg', '/proxy.php?u=', '/proxy.php?u=https://cdn.example.net/a.jpg'],
            'query only' => ['?image=123', null, 'https://example.com/shop/item?image=123'],
            'dot segments' => ['../img/a.jpg', null, 'https://example.com/img/a.jpg'],
            'leading zero width space' => ["\u{200B}/images/a.jpg", null, 'https://example.com/images/a.jpg'],
        ];
    }

    /**
     * A relative image src is relative to the store page, not to PriceBuddy. A store
     * that prepends its own path, such as a local image proxy, keeps that path.
     */
    #[DataProvider('scrapedImageCases')]
    public function test_a_relative_image_resolves_against_the_scraped_page(string $src, ?string $prepend, string $expected)
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
                'image' => ['type' => 'selector', 'value' => 'img|src', 'prepend' => $prepend],
            ],
        ]);

        Http::fake(['*' => Http::response('<html><head><title>Example product</title></head><body><span class="price">$25</span><img src="'.$src.'"></body></html>')]);

        $result = ScrapeUrl::new('https://example.com/shop/item?id=1')->setMaxAttempts(1)->scrape(['use_cache' => false]);

        $this->assertSame($expected, $result['image']);
    }

    /**
     * An error page can carry a title, so it is reported as a failed scrape rather than
     * parsed, and it is not cached: the next scrape fetches the page again.
     */
    public function test_error_response_is_a_failed_scrape_and_is_not_cached()
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
        ]);

        Http::fake(['*' => Http::sequence()
            ->push('<html><head><title>503 Service Temporarily Unavailable</title></head></html>', 503)
            ->push('<html><head><title>Example product</title></head><body><span class="price">$25</span></body></html>'),
        ]);

        $failed = ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape();

        $this->assertTrue($failed[ScrapeUrl::SCRAPE_FAILED_KEY] ?? false);
        $this->assertArrayNotHasKey('title', $failed);

        $result = ScrapeUrl::new(self::TEST_URL)->setMaxAttempts(1)->scrape();

        $this->assertArrayNotHasKey(ScrapeUrl::SCRAPE_FAILED_KEY, $result);
        $this->assertSame('Example product', $result['title']);
        $this->assertSame('$25', $result['price']);
    }

    public function test_looks_like_not_found_page_detects_common_markers()
    {
        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $method = new ReflectionMethod(ScrapeUrl::class, 'looksLikeNotFoundPage');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($scrapeUrl, '404 Not Found', ''));
        $this->assertTrue($method->invoke($scrapeUrl, 'Page not found', ''));
        $this->assertTrue($method->invoke($scrapeUrl, 'Widget', '<body class="template-404"></body>'));
        $this->assertTrue($method->invoke($scrapeUrl, 'Widget', '<html data-page-type="404"></html>'));
        $this->assertTrue($method->invoke(
            $scrapeUrl,
            'Widget',
            '<link rel="canonical" href="https://example.com/404">'
        ));
        $this->assertTrue($method->invoke(
            $scrapeUrl,
            'Widget',
            '<link href="https://example.com/404" rel="canonical">'
        ));
        $this->assertFalse($method->invoke($scrapeUrl, 'Pellet Grill', '<body><p>$899 product</p></body>'));
    }

    /**
     * "404" is a real model number on plenty of products, so it must not condemn a page
     * on its own — only alongside error wording, or as the entire title.
     */
    public function test_looks_like_not_found_page_ignores_404_used_as_a_model_number()
    {
        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $method = new ReflectionMethod(ScrapeUrl::class, 'looksLikeNotFoundPage');

        foreach (['Roland SP-404', 'Roland SP-404MKII Sampler', 'Peugeot 404 Wing Mirror', 'AR-404 Amplifier'] as $title) {
            $this->assertFalse(
                $method->invoke($scrapeUrl, $title, '<body><p>$899</p></body>'),
                $title.' should not be treated as a 404 page'
            );
        }

        foreach (['404', '404 Error', 'Error 404 | Store', '404 - Page Not Found'] as $title) {
            $this->assertTrue(
                $method->invoke($scrapeUrl, $title, ''),
                $title.' should be treated as a 404 page'
            );
        }
    }

    /**
     * The 404 body markers must be anchored to the attribute they belong to, so a theme's
     * bundled CSS or JSON mentioning a 404 template cannot condemn a real product page.
     */
    public function test_looks_like_not_found_page_ignores_incidental_404_mentions_in_body()
    {
        $scrapeUrl = ScrapeUrl::new(self::TEST_URL);
        $method = new ReflectionMethod(ScrapeUrl::class, 'looksLikeNotFoundPage');

        $this->assertFalse($method->invoke(
            $scrapeUrl,
            'Pellet Grill',
            '<style>.template-404 .banner { display: none; }</style><body class="template-product"><p>$899</p></body>'
        ));

        $this->assertFalse($method->invoke(
            $scrapeUrl,
            'Pellet Grill',
            '<a href="https://example.com/404">Report a broken link</a>'
        ));
    }

    /**
     * The store's availability match config must not be able to re-interpret a soft 404
     * back into "in stock" — the page simply has no product on it.
     */
    public function test_soft_404_resolves_to_discontinued_despite_a_store_availability_match_config()
    {
        $this->store->update([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'availability' => [
                    'type' => 'selector',
                    'value' => '.stock',
                    'match' => [
                        'out_of_stock' => ['type' => 'match', 'value' => 'Sold out'],
                        'default' => 'in_stock',
                    ],
                ],
            ],
        ]);

        $strategy = $this->store->fresh()->scrape_strategy->availability;

        $this->assertSame(
            StockStatus::InStock,
            ScrapeUrl::resolveStockStatus(['availability' => 'https://schema.org/Discontinued'], $strategy),
            'sanity check: the raw availability value alone is overridden by the match config default'
        );

        $this->assertSame(
            StockStatus::Discontinued,
            ScrapeUrl::resolveStockStatus([
                'availability' => 'https://schema.org/Discontinued',
                ScrapeUrl::NOT_FOUND_KEY => true,
            ], $strategy)
        );
    }

    public static function stockResultCases(): array
    {
        return [
            'no scrape result' => [null, false],
            'failed fetch' => [[ScrapeUrl::SCRAPE_FAILED_KEY => true], false],
            'failed fetch with an out of stock value' => [[ScrapeUrl::SCRAPE_FAILED_KEY => true, 'title' => 'Example product', 'availability' => 'OutOfStock'], false],
            'empty page' => [['title' => null, 'price' => null, 'availability' => null, 'body' => ''], false],
            'in stock page without a price' => [['title' => 'Example product', 'price' => null, 'availability' => null], false],
            'out of stock value without a title' => [['title' => null, 'price' => null, 'availability' => 'OutOfStock'], true],
            'price without a title' => [['title' => null, 'price' => '9.99', 'availability' => null], true],
            'product page with a price' => [['title' => 'Example product', 'price' => '9.99', 'availability' => null], true],
            'out of stock product page without a price' => [['title' => 'Example product', 'price' => null, 'availability' => 'OutOfStock'], true],
            'soft 404' => [['title' => null, 'price' => null, ScrapeUrl::NOT_FOUND_KEY => true], true],
        ];
    }

    /**
     * @dataProvider stockResultCases
     */
    public function test_has_stock_result(?array $scrapeResult, bool $expected)
    {
        $this->assertSame($expected, ScrapeUrl::hasStockResult($scrapeResult, null));
    }
}
