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
use App\Services\Scrapers\Providers\Presets\AsinProvider;
use App\Services\Scrapers\Providers\Presets\AsinScraper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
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

class AsinProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'asin_secret-key-4821';

    private const string AMAZON_URL = 'https://www.amazon.com/Lexar-PLAY-PRO-Express-Card/dp/B0DYB9TNB4/ref=sr_1_1?th=1';

    private const string PRODUCTS_ENDPOINT = 'https://www.asin.dev/api/v1/products';

    private const string PRODUCT_ID = '8f0b3c7e-2a4d-4e51-9c1a-6d2f1b9e7a30';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Store::query()->delete();
        Http::preventStrayRequests();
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
    private function configure(array $settings = []): AsinProvider
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['asin' => ['enabled' => true, 'api_key' => Crypt::encryptString(self::KEY), ...$settings]],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();

        $provider = resolve(ScraperProviderRegistry::class)->get('asin');
        $this->assertInstanceOf(AsinProvider::class, $provider);

        return $provider;
    }

    /**
     * The product answer, with some fields replaced.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function product(array $changes = []): array
    {
        $product = json_decode((string) file_get_contents(base_path('tests/Fixtures/Asin/product.json')), true);

        return [...$product, ...$changes];
    }

    /**
     * Fake the API: POST /products answers with the product and the status,
     * PATCH /products/{id} answers with the patched product.
     *
     * @param  array<string, mixed>  $product
     */
    private function fakeApi(array $product, int $status = 200, int $patchStatus = 200): void
    {
        Http::fake(function (Request $request) use ($product, $status, $patchStatus) {
            if ($request->method() === 'PATCH') {
                return Http::response([...$product, 'alert_on_drop' => false], $patchStatus);
            }

            return Http::response($product, $status);
        });
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function asinStore(array $settings = []): Store
    {
        return Store::factory()->create([
            'domains' => [['domain' => 'www.amazon.com']],
            'scrape_strategy' => [
                'title' => ['type' => 'schema_org', 'value' => null],
                'price' => ['type' => 'schema_org', 'value' => null],
                'image' => ['type' => 'schema_org', 'value' => null],
                'availability' => ['type' => 'schema_org', 'value' => null],
            ],
            'settings' => [
                'scraper_service' => 'asin',
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD'],
                ...$settings,
            ],
        ]);
    }

    public function test_preset_declares_a_billed_product_api(): void
    {
        $provider = $this->configure();

        $this->assertSame('Asin', $provider->label());
        $this->assertTrue($provider->isEnabled());
        $this->assertTrue($provider->isBilled());
        $this->assertFalse($provider->returnsHtml());
        $this->assertTrue($provider->returnsNumericPrice());
        $this->assertSame([], $provider->storeOptionKeys());
        $this->assertSame(['api_key'], $provider->secretFields());
        $this->assertSame(60, $provider->requestTimeout());
        $this->assertSame(90, $this->configure(['timeout' => '90'])->requestTimeout());
        $this->assertSame(60, $this->configure(['timeout' => '0'])->requestTimeout());
        $this->assertFalse($this->configure(['api_key' => null])->isEnabled());
        $this->assertInstanceOf(AsinScraper::class, $this->configure()->makeScraper());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function amazonUrls(): array
    {
        return [
            'us dp with slug and query' => [self::AMAZON_URL, 'B0DYB9TNB4', 'com'],
            'us gp/product, lower case, no www' => ['https://amazon.com/gp/product/b0dyb9tnb4', 'B0DYB9TNB4', 'com'],
            'uk dp' => ['https://www.amazon.co.uk/dp/B07Z75ZRSL', 'B07Z75ZRSL', 'co.uk'],
            'de with ref' => ['https://www.amazon.de/Western-Digital-24TB/dp/B0CNT1RNZ8?ref_=ast_sto_dp', 'B0CNT1RNZ8', 'de'],
            'jp mobile' => ['https://www.amazon.co.jp/gp/aw/d/B0DYB9TNB4/', 'B0DYB9TNB4', 'co.jp'],
            'br' => ['https://www.amazon.com.br/dp/B0DYB9TNB4', 'B0DYB9TNB4', 'com.br'],
            'in' => ['https://www.amazon.in/dp/B0DYB9TNB4', 'B0DYB9TNB4', 'in'],
        ];
    }

    #[DataProvider('amazonUrls')]
    public function test_amazon_urls_map_to_asin_and_marketplace(string $url, string $asin, string $marketplace): void
    {
        $provider = $this->configure();

        $this->assertSame(
            ['method' => 'POST', 'endpoint' => '/products', 'json' => ['product' => $asin, 'marketplace' => $marketplace, 'wait' => true]],
            $provider->requestFor($url)
        );
        $this->assertTrue($provider->supportsUrl($url));
    }

    public function test_other_urls_are_not_supported(): void
    {
        $provider = $this->configure();

        foreach ([
            'https://www.amazon.com/s?k=sd+card',
            // A marketplace Asin does not serve.
            'https://www.amazon.com.au/dp/B0DYB9TNB4',
            'https://www.amazon.xyz/dp/B0DYB9TNB4',
            'https://www.walmart.com/ip/13544111159',
            'https://example.com/dp/B0DYB9TNB4',
            'https://amazon.com.example.com/dp/B0DYB9TNB4',
        ] as $url) {
            $this->assertNull($provider->requestFor($url), $url);
            $this->assertFalse($provider->supportsUrl($url), $url);
        }

        $this->assertStringContainsString('amazon.com, amazon.co.uk', $provider->unsupportedUrlMessage());
    }

    public function test_request_has_bearer_auth_and_json_body(): void
    {
        $this->fakeApi($this->product());

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame('B0DYB9TNB4', $scraper->getJson('asin')->first());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::PRODUCTS_ENDPOINT
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request->isJson()
            && $request->data() === ['product' => 'B0DYB9TNB4', 'marketplace' => 'com', 'wait' => true]);
    }

    public function test_scrape_with_a_schema_org_store_reads_title_price_image_and_stock(): void
    {
        $store = $this->asinStore();
        $this->fakeApi($this->product());

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->scrape();

        $this->assertSame('Lexar 1TB PLAY PRO micro SD Express Card, 900MB/s Read, 4K, V30, UHS-I', $scrape['title']);
        $this->assertSame(429.99, $scrape['price']);
        $this->assertSame('https://m.media-amazon.com/images/I/61z50jYMXkL._AC_SL1500_.jpg', $scrape['image']);
        $this->assertSame(StockStatus::InStock, ScrapeUrl::resolveStockStatus($scrape, $store->scrape_strategy->availability));
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'amazon.com'));
    }

    public function test_a_product_added_by_the_request_gets_its_drop_alert_turned_off(): void
    {
        $this->fakeApi($this->product(), 201);

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(429.99, $scraper->getJson('price')->first());
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
            && $request->url() === self::PRODUCTS_ENDPOINT.'/'.self::PRODUCT_ID
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request->data() === ['alert_on_drop' => false]);
    }

    public function test_a_product_already_tracked_keeps_its_alert(): void
    {
        $this->fakeApi($this->product(), 200);

        $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_a_new_product_without_an_alert_is_not_patched(): void
    {
        $this->fakeApi($this->product(['alert_on_drop' => false]), 201);

        $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_a_failed_alert_update_is_logged_and_keeps_the_price(): void
    {
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push($event->message));
        $this->fakeApi($this->product(), 201, 500);

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(429.99, $scraper->getJson('price')->first());
        $this->assertContains('Scraper provider could not turn off the drop alert', $logged->all());
    }

    public function test_an_alert_update_that_cannot_connect_never_logs_the_key(): void
    {
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push([$event->message, $event->context]));
        Http::fake(function (Request $request) {
            if ($request->method() === 'PATCH') {
                throw new ConnectionException('cURL error 28 for Bearer '.self::KEY);
            }

            return Http::response($this->product(), 201);
        });

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertStringContainsString('could not turn off the drop alert', (string) json_encode($logged->all()));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($logged->all()));
    }

    public function test_the_alert_update_is_skipped_when_the_post_used_up_the_timeout(): void
    {
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push($event->message));
        Http::fake(function (Request $request) {
            if ($request->method() === 'POST') {
                // The POST takes the whole one-second timeout.
                usleep(1_050_000);
            }

            return Http::response($this->product(), 201);
        });

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->setRequestTimeout(1)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(429.99, $scraper->getJson('price')->first());
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
        $this->assertContains('Scraper provider had no time left to turn off the drop alert', $logged->all());
    }

    public function test_an_unexpected_product_id_is_never_put_in_the_path(): void
    {
        $this->fakeApi($this->product(['product_id' => '../../account']), 201);

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_out_of_stock_comes_from_in_stock(): void
    {
        $store = $this->asinStore();
        $this->fakeApi($this->product(['in_stock' => false, 'stock' => 'Currently unavailable.']));

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->setSendUiNotifications(false)->scrape();

        $this->assertSame(429.99, $scrape['price']);
        $this->assertSame(StockStatus::OutOfStock, ScrapeUrl::resolveStockStatus($scrape, $store->scrape_strategy->availability));
    }

    public function test_without_a_stock_flag_a_missing_price_is_out_of_stock(): void
    {
        $provider = $this->configure();

        $this->assertTrue($provider->isOutOfStock($this->product(['in_stock' => null, 'price' => null])));
        $this->assertFalse($provider->isOutOfStock($this->product(['in_stock' => null])));
        $this->assertFalse($provider->isOutOfStock($this->product(['in_stock' => true, 'price' => null])));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function checksThatDidNotGoThrough(): array
    {
        return [
            'paused' => [['status' => 'paused', 'pause_reason' => 'user'], 'Asin does not check this product because it is paused in your watchlist. Resume it in Asin to get new prices.'],
            'no credits' => [['last_error' => 'insufficient_credits'], 'Asin has no credits left to check this product, top up at https://www.asin.dev to resume checks'],
            'email not verified' => [['last_error' => 'email_not_verified'], 'Asin checks start once the email of your Asin account is confirmed'],
            'not found' => [['last_error' => 'product_not_found'], 'Asin found no Amazon product for this ASIN on this marketplace'],
            'amazon down' => [['last_error' => 'amazon_unavailable'], 'Asin could not read Amazon at the last check, try again later'],
            'unknown reason' => [['last_error' => 'something_new'], 'Asin could not check this product (something_new)'],
            'first check still running' => [['checking' => true, 'title' => null, 'price' => null, 'in_stock' => null], 'Asin is still checking this product, try again in a minute'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('checksThatDidNotGoThrough')]
    public function test_a_check_that_did_not_go_through_is_an_error_and_is_not_cached(array $changes, string $message): void
    {
        $this->fakeApi($this->product($changes));

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(true)->get();

        $this->assertSame('', $scraper->getBody());
        $this->assertSame($message, data_get($scraper->getErrors(), '0.message'));
        $this->assertTrue(data_get($scraper->getErrors(), '0.'.ScrapeUrl::PROVIDER_ERROR_KEY));
        $this->assertSame([], $scraper->getSchemaOrg()->all());
        $this->assertFalse(Cache::has($scraper->requestCacheKey()));
    }

    public function test_a_check_already_running_on_a_known_product_still_reads_its_price(): void
    {
        $this->fakeApi($this->product(['checking' => true]));

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(false)->get();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame(429.99, $scraper->getJson('price')->first());
    }

    public function test_a_successful_answer_is_cached(): void
    {
        $this->fakeApi($this->product());

        $first = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(true)->get();
        $second = $this->configure()->makeScraper()->from(self::AMAZON_URL.'&tag=tracking')->setUseCache(true)->get();

        $this->assertNotSame('', $first->getBody());
        $this->assertSame($first->getBody(), $second->getBody());
        $this->assertStringNotContainsString(self::KEY, $first->requestCacheKey());
    }

    public function test_a_de_d_e_store_saves_the_numeric_price(): void
    {
        $store = $this->asinStore(['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]);
        $this->fakeApi($this->product(['price' => 1299.99, 'currency' => 'EUR']));
        $url = Url::factory()->createOne([
            'url' => self::AMAZON_URL,
            'product_id' => Product::factory()->create()->id,
            'store_id' => $store->id,
        ]);

        $price = $url->updatePrice();

        $this->assertNotNull($price);
        $this->assertEquals(1299.99, data_get($price, 'price'));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function errorResponses(): array
    {
        return [
            'bad link' => [400, 'Asin API could not read this product link (400): No product here'],
            'bad key' => [401, 'Asin API rejected the key (401), check the API key in the scraper provider settings: No product here'],
            'monthly requests used up' => [402, 'Asin API requests of the month are used up (402), they start again on the 1st: No product here'],
            'product limit' => [403, 'Asin API refused to add this product (403): No product here'],
            'rate limited' => [429, 'Asin API rate limit reached (429), try again later: No product here'],
            'down' => [500, 'Asin API error (500): No product here'],
        ];
    }

    #[DataProvider('errorResponses')]
    public function test_api_errors_give_readable_messages(int $status, string $message): void
    {
        $this->fakeApi(['error' => ['code' => 'some_code', 'message' => 'No product here', 'key' => self::KEY]], $status);

        $scraper = $this->configure()->makeScraper()->from(self::AMAZON_URL)->setUseCache(true)->get();

        $this->assertSame('', $scraper->getBody());
        $this->assertSame($status, data_get($scraper->getErrors(), '0.code'));
        $this->assertSame($message, data_get($scraper->getErrors(), '0.message'));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($scraper->getErrors()));
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function errorDetailsWithTheKey(): array
    {
        return [
            'whole key in the detail' => ['Invalid API key '.self::KEY.' for this account'],
            // Unredacted, a cut at 200 characters would keep "asin_secr".
            'key crosses the 200 character cut' => [str_repeat('a', 190).self::KEY.' trailing text'],
        ];
    }

    #[DataProvider('errorDetailsWithTheKey')]
    public function test_an_error_detail_with_the_key_never_shows_any_part_of_it(string $detail): void
    {
        $this->asinStore();
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push([$event->message, $event->context]));
        $this->fakeApi(['error' => ['code' => 'unauthorized', 'message' => $detail]], 401);

        $scrape = ScrapeUrl::new(self::AMAZON_URL)->setSendUiNotifications(false)->scrape();

        $errors = (string) json_encode($scrape['errors'] ?? null);
        $this->assertStringContainsString('Asin API rejected the key (401)', $errors);
        $this->assertNotEmpty($logged);

        foreach ([$errors, (string) json_encode($logged->all())] as $text) {
            for ($start = 0; $start <= strlen(self::KEY) - 8; $start++) {
                $this->assertStringNotContainsString(substr(self::KEY, $start, 8), $text);
            }
        }
    }

    public function test_picking_asin_in_the_store_form_sets_schema_org_strategies(): void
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
            ->fillForm(['settings.scraper_service' => 'asin'])
            ->assertFormFieldIsHidden('settings.scraper_service_settings')
            ->assertFormSet([
                'scrape_strategy.title.type' => 'schema_org',
                'scrape_strategy.price.type' => 'schema_org',
                'scrape_strategy.image.type' => 'schema_org',
                'scrape_strategy.availability.type' => 'schema_org',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('asin', $store->scraper_service);
        $this->assertSame(ScraperStrategyType::SchemaOrg, $store->scrape_strategy->price?->type);
    }

    public function test_messages_are_translated(): void
    {
        $provider = $this->configure();
        $paused = $this->product(['status' => 'paused']);

        foreach (['de', 'it', 'ar'] as $locale) {
            app()->setLocale($locale);

            $this->assertStringNotContainsString('watchlist', $provider->description(), $locale);
            $this->assertStringNotContainsString('paused in your watchlist', (string) $provider->checkProblem($paused), $locale);
            $this->assertStringContainsString('amazon.co.jp', $provider->unsupportedUrlMessage(), $locale);
        }
    }

    public function test_the_provider_timeout_is_the_scraper_default_and_a_set_timeout_wins(): void
    {
        $scraper = $this->configure()->makeScraper();

        $this->assertSame(60, $scraper->getRequestTimeout());

        $scraper->setRequestTimeout(5);
        $this->assertSame(5, $scraper->getRequest()->getOptions()['timeout']);
    }
}
