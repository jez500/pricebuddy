<?php

namespace Tests\Feature\Services;

use App\Enums\ScraperStrategyType;
use App\Enums\StockStatus;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\Presets\ScavioProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScavioProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'scavio-secret-789';

    private const string AMAZON_URL = 'https://www.amazon.com/Lexar-PLAY-PRO-Express-Card/dp/B0DYB9TNB4/ref=sr_1_1?th=1';

    private const string WALMART_URL = 'https://www.walmart.com/ip/JLAB-STUDIO2-WIRELESS-HEADPHONE-BLACK/13544111159';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Store::query()->delete();
        $this->configure();
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function configure(array $settings = []): ScavioProvider
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['scavio' => ['enabled' => true, 'api_key' => Crypt::encryptString(self::KEY), ...$settings]],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();

        $provider = resolve(ScraperProviderRegistry::class)->get('scavio');
        $this->assertInstanceOf(ScavioProvider::class, $provider);

        return $provider;
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/Scavio/'.$name.'.json')), true);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function scavioStore(string $domain = 'www.amazon.com', array $settings = []): Store
    {
        return Store::factory()->create([
            'domains' => [['domain' => $domain]],
            'scrape_strategy' => [
                'title' => ['type' => 'schema_org', 'value' => null],
                'price' => ['type' => 'schema_org', 'value' => null],
                'image' => ['type' => 'schema_org', 'value' => null],
                'availability' => ['type' => 'schema_org', 'value' => null],
            ],
            'settings' => [
                'scraper_service' => 'scavio',
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD'],
                ...$settings,
            ],
        ]);
    }

    public function test_preset_declares_a_billed_product_api(): void
    {
        $provider = $this->configure();

        $this->assertSame('Scavio', $provider->label());
        $this->assertTrue($provider->isEnabled());
        $this->assertTrue($provider->isBilled());
        $this->assertFalse($provider->returnsHtml());
        $this->assertTrue($provider->returnsNumericPrice());
        $this->assertSame(['api_key'], $provider->secretFields());
        $this->assertSame(90, $provider->requestTimeout());
        $this->assertSame(120, $this->configure(['timeout' => '120'])->requestTimeout());
        $this->assertSame(90, $this->configure(['timeout' => '0'])->requestTimeout());
        $this->assertFalse($this->configure(['api_key' => null])->isEnabled());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function amazonUrls(): array
    {
        return [
            'uk dp' => ['https://www.amazon.co.uk/dp/B07Z75ZRSL', 'B07Z75ZRSL', 'gb'],
            'us gp/product, lower case' => ['https://amazon.com/gp/product/b0dyb9tnb4', 'B0DYB9TNB4', 'us'],
            'de with slug and query' => ['https://www.amazon.de/Western-Digital-24TB/dp/B0CNT1RNZ8?ref_=ast_sto_dp', 'B0CNT1RNZ8', 'de'],
            'jp mobile' => ['https://www.amazon.co.jp/gp/aw/d/B0DYB9TNB4/', 'B0DYB9TNB4', 'jp'],
        ];
    }

    #[DataProvider('amazonUrls')]
    public function test_amazon_urls_map_to_asin_and_country(string $url, string $asin, string $country): void
    {
        $provider = $this->configure();

        $this->assertSame(
            ['method' => 'POST', 'endpoint' => '/api/v1/amazon/product', 'json' => ['asin' => $asin, 'country' => $country]],
            $provider->requestFor($url)
        );
        $this->assertTrue($provider->supportsUrl($url));
    }

    public function test_walmart_url_maps_to_product_id(): void
    {
        $provider = $this->configure();

        $this->assertSame(
            ['method' => 'POST', 'endpoint' => '/api/v1/walmart/product', 'json' => ['product_id' => '13544111159']],
            $provider->requestFor(self::WALMART_URL)
        );
        $this->assertSame(['product_id' => '13544111159'], $provider->requestFor('https://walmart.com/ip/13544111159?athbdg=L1600')['json'] ?? null);
    }

    public function test_other_urls_are_not_supported(): void
    {
        $provider = $this->configure();

        foreach ([
            'https://www.amazon.com/s?k=sd+card',
            'https://www.amazon.xyz/dp/B0DYB9TNB4',
            'https://www.walmart.ca/en/ip/13544111159',
            'https://www.walmart.com/search?q=headphones',
            'https://example.com/dp/B0DYB9TNB4',
        ] as $url) {
            $this->assertNull($provider->requestFor($url), $url);
            $this->assertFalse($provider->supportsUrl($url), $url);
        }
    }

    public function test_request_has_bearer_auth_and_json_body(): void
    {
        Http::fake(['api.scavio.dev/*' => Http::response($this->fixture('amazon-product'))]);

        $scraper = $this->configure(['timeout' => '45'])->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame('B0DYB9TNB4', $scraper->getJson('data.asin')->first());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.scavio.dev/api/v1/amazon/product'
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request->isJson()
            && $request->data() === ['asin' => 'B0DYB9TNB4', 'country' => 'us']);
    }

    public function test_scrape_with_a_schema_org_store_reads_title_price_and_stock(): void
    {
        $store = $this->scavioStore();
        Http::fake(['api.scavio.dev/*' => Http::response($this->fixture('amazon-product'))]);

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->scrape();

        $this->assertSame('Lexar 1TB PLAY PRO micro SD Express Card, 900MB/s Read, 4K, V30, UHS-I', $scrape['title']);
        $this->assertSame(429.99, $scrape['price']);
        $this->assertSame('https://m.media-amazon.com/images/I/61z50jYMXkL._AC_SL1500_.jpg', $scrape['image']);
        $this->assertSame(StockStatus::InStock, ScrapeUrl::resolveStockStatus($scrape, $store->scrape_strategy->availability));
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'amazon.com'));
    }

    public function test_walmart_out_of_stock_flag_is_used(): void
    {
        $store = $this->scavioStore('www.walmart.com');
        $response = $this->fixture('walmart-product');
        $response['data']['out_of_stock'] = true;
        Http::fake(['api.scavio.dev/*' => Http::response($response)]);

        $scrape = ScrapeUrl::new(self::WALMART_URL)->setSendUiNotifications(false)->scrape();

        $this->assertSame('JLab Studio 2 Wireless Headphones - Black; Lab Quality Sound', $scrape['title']);
        $this->assertSame(31.87, $scrape['price']);
        $this->assertSame(StockStatus::OutOfStock, ScrapeUrl::resolveStockStatus($scrape, $store->scrape_strategy->availability));
    }

    public function test_amazon_without_a_price_is_out_of_stock(): void
    {
        $store = $this->scavioStore();
        $response = $this->fixture('amazon-product');
        $response['data']['price'] = null;
        $response['data']['availability'] = 'Currently unavailable.';
        Http::fake(['api.scavio.dev/*' => Http::response($response)]);

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->setSendUiNotifications(false)->scrape();

        $this->assertNotEmpty($scrape['title']);
        $this->assertNull($scrape['price']);
        $this->assertSame(StockStatus::OutOfStock, ScrapeUrl::resolveStockStatus($scrape, $store->scrape_strategy->availability));
    }

    public function test_a_de_d_e_store_saves_1299_99_from_the_string_1299_99(): void
    {
        $store = $this->scavioStore(settings: ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]);
        $response = $this->fixture('amazon-product');
        $response['data']['price'] = '1299.99';
        Http::fake(['api.scavio.dev/*' => Http::response($response)]);
        $url = Url::factory()->createOne([
            'url' => self::AMAZON_URL,
            'product_id' => Product::factory()->create()->id,
            'store_id' => $store->id,
        ]);

        $price = $url->updatePrice();

        $this->assertNotNull($price);
        $this->assertEquals(1299.99, data_get($price, 'price'));
    }

    public function test_a_price_with_a_comma_is_left_to_the_store_locale(): void
    {
        $this->scavioStore(settings: ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]);
        $response = $this->fixture('amazon-product');
        $response['data']['price'] = '1.299,99';
        Http::fake(['api.scavio.dev/*' => Http::response($response)]);

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->scrape();

        $this->assertSame('1.299,99', $scrape['price']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function errorResponses(): array
    {
        return [
            'no credits' => [402, 'Scavio API credits are used up (402), top up at https://scavio.dev to resume checks: Out of credits'],
            'rate limited' => [429, 'Scavio API rate limit reached (429), try again later: Out of credits'],
            'bad key' => [401, 'Scavio API rejected the key (401), check the API key in the scraper provider settings: Out of credits'],
            'not found' => [404, 'Scavio API could not find this product (404): Out of credits'],
            'upstream down' => [502, 'Scavio API error (502): Out of credits'],
        ];
    }

    #[DataProvider('errorResponses')]
    public function test_402_and_429_give_readable_errors(int $status, string $message): void
    {
        Http::fake(['api.scavio.dev/*' => Http::response(['error' => 'Out of credits', 'key' => self::KEY], $status)]);

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(true)->get();

        $this->assertSame('', $scraper->getBody());
        $this->assertSame($status, data_get($scraper->getErrors(), '0.code'));
        $this->assertSame($message, data_get($scraper->getErrors(), '0.message'));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($scraper->getErrors()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function errorDetailsWithTheKey(): array
    {
        return [
            'whole key in the detail' => ['Invalid API key '.self::KEY.' for this account'],
            // Unredacted, a cut at 200 characters would keep "scavio-sec".
            'key crosses the 200 character cut' => [str_repeat('a', 190).self::KEY.' trailing text'],
        ];
    }

    #[DataProvider('errorDetailsWithTheKey')]
    public function test_an_error_detail_with_the_key_never_shows_any_part_of_it(string $detail): void
    {
        $this->scavioStore();
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push([$event->message, $event->context]));
        Http::fake(['api.scavio.dev/*' => Http::response(['error' => $detail], 401)]);

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->setSendUiNotifications(false)->scrape();

        $errors = (string) json_encode($scrape['errors'] ?? null);
        $this->assertStringContainsString('Scavio API rejected the key (401)', $errors);
        $this->assertNotEmpty($logged);

        foreach ([$errors, (string) json_encode($logged->all())] as $text) {
            for ($start = 0; $start <= strlen(self::KEY) - 8; $start++) {
                $this->assertStringNotContainsString(substr(self::KEY, $start, 8), $text);
            }
        }
    }

    public function test_the_options_box_is_hidden_for_a_provider_without_store_options(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scavio' => ['enabled' => true, 'api_key' => Crypt::encryptString(self::KEY)],
                'scrapingbee' => ['enabled' => true, 'api_key' => Crypt::encryptString('bee-key')],
            ],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
        $store = Store::factory()->create([
            'settings' => ['scraper_service' => 'http', 'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['settings.scraper_service' => 'scavio'])
            ->assertFormFieldIsHidden('settings.scraper_service_settings')
            ->fillForm(['settings.scraper_service' => 'scrapingbee'])
            ->assertFormFieldIsVisible('settings.scraper_service_settings')
            ->fillForm(['settings.scraper_service' => 'api'])
            ->assertFormFieldIsVisible('settings.scraper_service_settings');
    }

    public function test_picking_scavio_in_the_store_form_sets_schema_org_strategies(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $store = Store::factory()->create([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'h1'],
                'price' => ['type' => 'selector', 'value' => '.price'],
                'image' => ['type' => 'selector', 'value' => 'img'],
                'availability' => ['type' => 'selector', 'value' => '.stock'],
            ],
            'settings' => ['scraper_service' => 'http', 'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertFormSet(['scrape_strategy.title.type' => 'selector'])
            ->fillForm(['settings.scraper_service' => 'scavio'])
            ->assertFormSet([
                'scrape_strategy.title.type' => 'schema_org',
                'scrape_strategy.price.type' => 'schema_org',
                'scrape_strategy.image.type' => 'schema_org',
                'scrape_strategy.availability.type' => 'schema_org',
            ])
            // The user can still change them.
            ->fillForm(['scrape_strategy.price.type' => 'json', 'scrape_strategy.price.value' => 'data.price'])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('scavio', $store->scraper_service);
        $this->assertSame(ScraperStrategyType::SchemaOrg, $store->scrape_strategy->title?->type);
        $this->assertSame(ScraperStrategyType::Json, $store->scrape_strategy->price?->type);
    }

    public function test_loading_a_scavio_store_keeps_its_strategies(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $store = Store::factory()->create([
            'scrape_strategy' => [
                'title' => ['type' => 'json', 'value' => 'data.title'],
                'price' => ['type' => 'json', 'value' => 'data.price'],
            ],
            'settings' => ['scraper_service' => 'scavio'],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertFormSet([
                'scrape_strategy.title.type' => 'json',
                'scrape_strategy.price.type' => 'json',
            ]);
    }

    public function test_picking_an_html_service_leaves_the_strategies(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $store = Store::factory()->create([
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'h1'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => ['scraper_service' => 'http'],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['settings.scraper_service' => 'api'])
            ->assertFormSet(['scrape_strategy.title.type' => 'selector']);
    }

    public function test_the_provider_timeout_is_the_scraper_default_and_a_set_timeout_wins(): void
    {
        $scraper = $this->configure()->makeScraper();

        $this->assertSame(90, $scraper->getRequestTimeout());

        $scraper->setRequestTimeout(5);
        $this->assertSame(5, $scraper->getRequest()->getOptions()['timeout']);
    }
}
