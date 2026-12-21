<?php

namespace Tests\Unit\Services;

use App\Enums\ScraperService;
use App\Models\Store;
use App\Services\AutoCreateStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AutoCreateStoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The loose "a $ followed by digits" price regex from config/price_buddy.php.
     */
    protected const string LOOSE_DOLLAR_REGEX = '~(?<![a-z0-9_.$=\[])\$(?!\d(?![\d,.])(?<=[\'"]\$\d)|\d[\'"]|\d\d[\'"](?=\s?[)+])(?<=,[\'"]\$\d\d[\'"]|,\s[\'"]\$\d\d[\'"]))([\d,]++(\.\d{2})?+)~';

    protected string $testUrl = 'http://example.com?product=1';

    protected string $html = '';

    protected function setUp(): void
    {
        parent::setUp();

        Store::all()->each(fn ($store) => $store->delete());
    }

    public function test_get_store_attributes()
    {
        $this->fakeResponse('basic-meta');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);
        $attributes = $autoCreateStore->getStoreAttributes();

        $this->assertSame('Example.com', data_get($attributes, 'name'));
        $this->assertSame(ScraperService::Http->value, data_get($attributes, 'settings.scraper_service'));

        $this->assertCount(2, $attributes['domains']);
        $this->assertSame('example.com', data_get($attributes, 'domains.0.domain'));

        $this->assertCount(3, $attributes['scrape_strategy']);
        $this->assertSame('meta[property="og:title"]|content', data_get($attributes, 'scrape_strategy.title.value'));
        $this->assertArrayHasKey('price', $attributes['scrape_strategy']);
        $this->assertArrayHasKey('image', $attributes['scrape_strategy']);
    }

    public function test_rule_parse_basic_meta()
    {
        $this->fakeResponse('basic-meta');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'meta[property="og:title"]|content',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'selector',
                'value' => 'meta[property="product:price:amount"]|content',
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_basic_meta_secure_image()
    {
        $this->fakeResponse('basic-meta-secure-image');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'meta[property="og:title"]|content',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'selector',
                'value' => 'meta[property="product:price:amount"]|content',
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image:secure_url"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_selector_1()
    {
        $this->fakeResponse('unstructured-selector-1');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'h1',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'selector',
                'value' => '[class^="price"]',
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'regex',
                'value' => '~\"(?:large|hiRes)\":\"(https?://[^\"]+)\"~',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_regex_1()
    {
        $this->fakeResponse('unstructured-regex-1');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'h1',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'regex',
                'value' => '~>\$([\d,]+(\.\d{2})?)<~',
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_regex_2()
    {
        $this->fakeResponse('unstructured-regex-2');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'h1',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'regex',
                'value' => self::LOOSE_DOLLAR_REGEX,
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_regex_3()
    {
        $this->fakeResponse('unstructured-regex-3');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'h1',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'regex',
                'value' => self::LOOSE_DOLLAR_REGEX,
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_regex_thousands_separator()
    {
        $this->fakeResponse('unstructured-regex-thousands');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'h1',
                'data' => 'My product',
            ],
            'price' => [
                'type' => 'regex',
                'value' => '~>\$([\d,]+(\.\d{2})?)<~',
                'data' => 3924.80,
            ],
            'image' => [
                'type' => 'selector',
                'value' => 'meta[property="og:image"]|content',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_unstructured_regex_ignores_javascript_backreferences()
    {
        $this->fakeResponse('unstructured-regex-js-backrefs');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'type' => 'regex',
            'value' => self::LOOSE_DOLLAR_REGEX,
            'data' => 59.79,
        ], data_get($autoCreateStore->strategyParse(), 'price'));
    }

    public function test_detect_fails_when_only_javascript_backreferences_look_like_prices()
    {
        $this->fakeResponse('unstructured-regex-js-backrefs-no-price');
        $autoCreateStore = (new AutoCreateStore($this->testUrl, $this->html))->setLogErrors(false);

        $this->assertNull($autoCreateStore->detect());
    }

    #[DataProvider('loosePriceRegexProvider')]
    public function test_loose_price_regex(string $text, ?string $expected)
    {
        $this->assertContains(self::LOOSE_DOLLAR_REGEX, config('price_buddy.auto_create_store_strategies.price.regex'));

        preg_match(self::LOOSE_DOLLAR_REGEX, $text, $matches);

        $this->assertSame($expected, $matches[1] ?? null);
    }

    public static function loosePriceRegexProvider(): array
    {
        return [
            'plain' => ['price $35 today', '35'],
            'decimals' => ['only $59.79', '59.79'],
            'thousands' => ['now $3,924.80', '3,924.80'],
            'currency prefix' => ['AU$59.79', '59.79'],
            'two letter prefix' => ['US$1,299.00', '1,299.00'],
            'start of string' => ['$12.50', '12.50'],
            'after tag' => ['<b>$9.99</b>', '9.99'],
            'regexp property' => ['return RegExp.$2;', null],
            'regexp index' => ['decodeURIComponent(RegExp["$1"])', null],
            'replacement string' => ['s.replace(re, "$1" + o)', null],
            'single quoted replacement' => ["s.replace(re, '\$1' + o)", null],
            'variable' => ['var a$1 = 2;', null],
            'end of sentence' => ['costs $59.', '59'],
            'currency suffix' => ['$20AUD', '20'],
            'replacement after symbol' => ['s.replace(re, "=$2")', null],
            'replacement after space' => ["s.replace(re, ' \$1')", null],
            'quoted value is read whole' => ['"AU$59.79"', '59.79'],
            'quoted price in html text' => ['WidgetOnly "$35" today', '35'],
            'single quoted price in html text' => ["only '\$1,299.00' now", '1,299.00'],
            'quoted one digit back-reference' => ['x = "$9";', null],
            'two digit replacement argument' => ['s.replace(re, "$10")', null],
            'two digit replacement argument without space' => ["s.replace(re,'\$12')", null],
            'two digit replacement before price' => ['s.replace(re, "$10"); Only AU$59.79 today', '59.79'],
            'quoted two digit price after a colon' => ['Today: "$35"', '35'],
            'two digit replacement before concatenation' => ['s.replace(re, "$10" + y)', null],
            'quoted two digit price in brackets' => ['Only ("$35") today', '35'],
            'quoted two digit price after a comma' => ['Today, "$35" only', '35'],
            'replacement before ampersand' => ['s.replace(re, "=$2&")', null],
            'query string replacement' => ['s.replace(re, "?a=$1&b")', null],
            'price before html entity' => ['only $35&nbsp;today', '35'],
        ];
    }

    public function test_rule_parse_unstructured_store_amazon()
    {
        $this->fakeResponse('unstructured-store-amazon');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'selector',
                'value' => 'title',
                'data' => 'My amazon product',
            ],
            'price' => [
                'type' => 'selector',
                'value' => '.a-price .a-offscreen',
                'data' => '35.00',
            ],
            'image' => [
                'type' => 'regex',
                'value' => '~\"(?:large|hiRes)\":\"(https?://[^\"]+)\"~',
                'data' => 'http://localhost/my-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_rule_parse_schema_org()
    {
        $this->fakeResponse('schema-org');
        $autoCreateStore = new AutoCreateStore($this->testUrl, $this->html);

        $this->assertEquals([
            'title' => [
                'type' => 'schema_org',
                'value' => null,
                'data' => 'Schema Product',
            ],
            'price' => [
                'type' => 'schema_org',
                'value' => null,
                'data' => '45.00',
            ],
            'image' => [
                'type' => 'schema_org',
                'value' => null,
                'data' => 'https://example.com/schema-image.jpg',
            ],
        ], $autoCreateStore->strategyParse());
    }

    public function test_detect_returns_schema_org_strategy_including_availability(): void
    {
        $json = json_encode([
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => 'Widget',
            'image' => 'https://x.test/w.png',
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => 'USD',
                'price' => 48.95,
                'availability' => 'https://schema.org/InStock',
            ],
        ]);
        $html = "<html><head><script type=\"application/ld+json\">{$json}</script></head><body></body></html>";

        $detected = (new AutoCreateStore('https://shop.test/p', $html))->detect();

        $this->assertSame('schema_org', data_get($detected, 'fields.title.type'));
        $this->assertSame('schema_org', data_get($detected, 'fields.price.type'));
        $this->assertSame('schema_org', data_get($detected, 'fields.image.type'));
        $this->assertSame('schema_org', data_get($detected, 'fields.availability.type'));
        $this->assertSame('Widget', data_get($detected, 'extracted.title'));
        $this->assertNotEmpty(data_get($detected, 'extracted.price'));
        $this->assertSame('https://schema.org/InStock', data_get($detected, 'extracted.availability'));
    }

    public function test_detect_returns_null_when_title_or_price_missing(): void
    {
        $detected = (new AutoCreateStore('https://shop.test/p', '<html><body><div>nothing</div></body></html>'))->detect();

        $this->assertNull($detected);
    }

    protected function getHtml(string $name): string
    {
        return file_get_contents(__DIR__.'/../../Fixtures/AutoCreateStore/'.$name.'.html');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: float}>
     */
    public static function regexPriceProvider(): array
    {
        return [
            'quoted json price with grouping' => ['<script>{"price": "1,299.00"}</script>', '~\"price\"\:\s?\"(.*?)\"~', 1299.0],
            'quoted json price with symbol' => ['<script>{"price": "$49.95"}</script>', '~\"price\"\:\s?\"(.*?)\"~', 49.95],
            'unquoted json price' => ['<script>{"price": 99.9}</script>', '~\"price\"\:\s?(\d[\d,]*(?:\.\d{1,2})?)~', 99.9],
            'dollar price wins over a token that contains Rs' => ['<p data-nonce="N9Rs5ZQ">x</p><span>$149.99</span>', '~>\$([\d,]+(\.\d{2})?)<~', 149.99],
            'rupee symbol' => ['<span>₹1,999</span>', '~₹\s*(\d[\d,]*(?:\.\d{2})?)~', 1999.0],
            'rupee abbreviation' => ['<span>Rs. 2,499.00</span>', '~(?<![A-Za-z0-9])Rs\.?\s*(\d[\d,]*(?:\.\d{2})?)~', 2499.0],
        ];
    }

    #[DataProvider('regexPriceProvider')]
    public function test_default_price_regexes(string $body, string $expectedRegex, float $expectedPrice): void
    {
        $html = '<html><head><title>My product</title></head><body><h1>My product</h1>'.$body.'</body></html>';
        $autoCreateStore = new AutoCreateStore($this->testUrl, $html);

        $price = $autoCreateStore->strategyParse()['price'];

        $this->assertSame('regex', $price['type']);
        $this->assertSame($expectedRegex, $price['value']);
        $this->assertEquals($expectedPrice, $price['data']);
    }

    protected function fakeResponse(string $name, string $domain = 'example.com*'): void
    {
        $this->html = $this->getHtml($name);

        Http::fake([
            $domain => Http::response($this->html),
        ]);
    }
}
