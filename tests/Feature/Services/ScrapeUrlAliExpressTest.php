<?php

namespace Tests\Feature\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\AiConfigHealer;
use App\Services\AliExpress\AliExpressApi;
use App\Services\Helpers\SettingsHelper;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * With the AliExpress integration set up, AliExpress products are read from the
 * AliExpress affiliate API with the install's own keys, not from their page.
 */
class ScrapeUrlAliExpressTest extends TestCase
{
    use RefreshDatabase;

    protected const string PRODUCT_URL = 'https://it.aliexpress.com/item/1005003378019857.html';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Store::query()->delete();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function setIntegration(array $overrides = []): void
    {
        SettingsHelper::setSetting('integrated_services', ['aliexpress' => array_merge([
            'enabled' => true,
            'app_key' => '12345',
            'app_secret' => Crypt::encryptString('secret'),
            'tracking_id' => 'my-tracking',
            'country' => 'IT',
            'language' => 'IT',
        ], $overrides)]);
        SettingsHelper::$settings = null;
        Once::flush();
    }

    protected function makeStore(string $locale = 'en_US', string $currency = 'EUR'): Store
    {
        return Store::factory()->createOne([
            'domains' => [['domain' => 'it.aliexpress.com']],
            'settings' => [
                'scraper_service' => 'http',
                'scraper_service_settings' => '',
                'locale_settings' => ['locale' => $locale, 'currency' => $currency],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function apiResponse(string $price = '1108.69', string $currency = 'EUR'): array
    {
        return ['aliexpress_affiliate_productdetail_get_response' => ['resp_result' => [
            'resp_code' => 200,
            'resp_msg' => 'Call succeeds',
            'result' => ['current_record_count' => 1, 'products' => ['product' => [[
                'product_id' => 1005003378019857,
                'product_title' => 'Mini PC N100 16GB',
                'target_sale_price' => $price,
                'target_sale_price_currency' => $currency,
                'product_main_image_url' => 'https://ae01.alicdn.com/kf/mini-pc.jpg',
                'promotion_link' => 'https://s.click.aliexpress.com/e/_abc',
            ]]]],
        ]]];
    }

    public function test_the_product_is_read_from_the_api(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake([AliExpressApi::ENDPOINT => Http::response(self::apiResponse()), '*' => Http::response('blocked', 403)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->scrape();

        $this->assertSame('Mini PC N100 16GB', $result['title']);
        $this->assertSame(1108.69, $result['price']);
        $this->assertSame('https://ae01.alicdn.com/kf/mini-pc.jpg', $result['image']);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $signed = $data;
            unset($signed['sign']);

            return $request->url() === AliExpressApi::ENDPOINT
                && $data['method'] === AliExpressApi::METHOD
                && $data['app_key'] === '12345'
                && $data['product_ids'] === '1005003378019857'
                && $data['target_currency'] === 'EUR'
                && $data['tracking_id'] === 'my-tracking'
                && $data['country'] === 'IT'
                && $data['target_language'] === 'IT'
                && $data['sign'] === AliExpressApi::sign('secret', $signed);
        });
    }

    public function test_the_saved_price_keeps_its_decimals_in_any_locale(): void
    {
        $this->setIntegration();
        $store = $this->makeStore('it_IT');
        Http::fake([AliExpressApi::ENDPOINT => Http::response(self::apiResponse()), '*' => Http::response('blocked', 403)]);

        $url = Url::factory()->for(Product::factory())->for($store)->createOne(['url' => self::PRODUCT_URL]);
        $url->updatePrice();

        $this->assertSame(1108.69, (float) $url->prices()->latest('id')->value('price'));
    }

    public function test_an_api_error_fails_the_scrape(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake([AliExpressApi::ENDPOINT => Http::response(['error_response' => [
            'code' => 'IncompleteSignature', 'msg' => 'The request signature does not conform to platform standards',
        ]])]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape();

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertArrayNotHasKey('price', $result);
        $this->assertStringContainsString('IncompleteSignature', $result['errors'][0]['message']);
        $this->assertTrue($result[ScrapeUrl::READ_FROM_API_KEY]);
    }

    public function test_a_price_in_another_currency_is_refused(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake([AliExpressApi::ENDPOINT => Http::response(self::apiResponse('120.00', 'USD'))]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape();

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertArrayNotHasKey('price', $result);
    }

    public function test_a_product_without_a_price_fails_the_scrape(): void
    {
        $this->setIntegration();
        $this->makeStore();
        $response = self::apiResponse();
        data_set($response, 'aliexpress_affiliate_productdetail_get_response.resp_result.result.products.product.0.target_sale_price', null);
        Http::fake([AliExpressApi::ENDPOINT => Http::response($response)]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape();

        // Failed, and marked as read from the API, so AI healing does not rewrite the
        // store's page strategy from the API's JSON.
        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertTrue($result[ScrapeUrl::READ_FROM_API_KEY]);
    }

    public function test_a_variant_request_reads_the_page(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake(['*' => Http::response('<html><head><title>Mini PC</title></head></html>')]);

        ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape(['with_variants' => true]);
        ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape(['variant' => ['values' => ['Black']]]);

        Http::assertNotSent(fn (Request $request): bool => $request->url() === AliExpressApi::ENDPOINT);
    }

    public function test_the_wait_for_other_calls_keeps_to_the_callers_timeout(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake([AliExpressApi::ENDPOINT => Http::response(self::apiResponse())]);

        // Another worker is calling the API.
        $lock = Cache::lock(AliExpressApi::LOCK_NAME, 60);
        $lock->get();

        $started = microtime(true);
        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->setRequestTimeout(1)->scrape();
        $lock->release();

        $this->assertLessThan(5, microtime(true) - $started);
        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        Http::assertNothingSent();
    }

    public function test_a_one_second_timeout_is_enough_when_no_other_call_waits(): void
    {
        $this->setIntegration();
        $this->makeStore();
        Http::fake([AliExpressApi::ENDPOINT => Http::response(self::apiResponse())]);

        $result = ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->setRequestTimeout(1)->scrape();

        $this->assertSame(1108.69, $result['price']);
        Http::assertSentCount(1);
    }

    public function test_creating_a_product_does_not_heal_the_store_from_an_api_result(): void
    {
        $this->setIntegration();
        $this->makeStore();
        $this->actingAs(User::factory()->create());
        $response = self::apiResponse();
        data_set($response, 'aliexpress_affiliate_productdetail_get_response.resp_result.result.products.product.0.target_sale_price', null);
        Http::fake([AliExpressApi::ENDPOINT => Http::response($response)]);
        $this->mock(AiConfigHealer::class, fn ($mock) => $mock->shouldNotReceive('healStoreForUrl'));

        $this->assertFalse(Url::createFromUrl(self::PRODUCT_URL, createStore: false));
    }

    public function test_without_the_integration_the_page_is_scraped(): void
    {
        $this->setIntegration(['enabled' => false]);
        $this->makeStore();
        Http::fake(['*' => Http::response('<html><head><title>Mini PC</title></head></html>')]);

        ScrapeUrl::new(self::PRODUCT_URL)->setMaxAttempts(1)->setSendUiNotifications(false)->scrape();

        Http::assertNotSent(fn (Request $request): bool => $request->url() === AliExpressApi::ENDPOINT);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::PRODUCT_URL);
    }

    public function test_an_incomplete_integration_is_off(): void
    {
        $this->setIntegration(['tracking_id' => '']);

        $this->assertNull(AliExpressApi::fromSettings());
    }
}
