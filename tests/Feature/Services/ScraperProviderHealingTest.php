<?php

namespace Tests\Feature\Services;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\Url;
use App\Services\AiConfigHealer;
use App\Services\AiService;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A provider API error (a bad key, used-up credits, a vendor rate limit) is not a
 * store block, so it must not start AI healing.
 */
class ScraperProviderHealingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Store::query()->delete();
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: int}>
     */
    public static function providerErrors(): array
    {
        $providers = [
            'fetch api (ScrapingBee)' => ['scrapingbee', 'app.scrapingbee.com/*', 'https://shop.example.com/widget'],
            'product api (Scavio)' => ['scavio', 'api.scavio.dev/*', 'https://www.amazon.com/Widget/dp/B0DYB9TNB4'],
            'product api (Asin)' => ['asin', 'www.asin.dev/api/v1/*', 'https://www.amazon.com/Widget/dp/B0DYB9TNB4'],
        ];

        $cases = [];

        foreach ($providers as $name => $provider) {
            foreach ([401, 403, 429] as $status) {
                $cases["{$name} {$status}"] = [...$provider, $status];
            }
        }

        return $cases;
    }

    #[DataProvider('providerErrors')]
    public function test_a_provider_api_error_does_not_start_healing(string $providerKey, string $apiPattern, string $target, int $status): void
    {
        $this->configure($providerKey);
        $this->mock(AiService::class, fn ($mock) => $mock->shouldReceive('runAgent')->never());

        Http::fake([
            $apiPattern => Http::response(['message' => 'Invalid API key'], $status),
            '*' => Http::response('<html><title>Widget</title><span class="price">$9.99</span></html>'),
        ]);

        $url = $this->url($providerKey, $target);
        $result = ScrapeUrl::new($target)->setSendUiNotifications(false)->scrape(['store' => $url->store, 'use_cache' => false]);

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertSame($status, data_get($result, 'errors.0.code'));

        $healed = AiConfigHealer::new()->heal($url, $result);

        $this->assertTrue($healed[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertNull($url->store->fresh()->getAiHealFailedAt());
        Http::assertSentCount(1);
    }

    public function test_a_blocked_target_page_still_starts_healing(): void
    {
        $this->configure('scrapfly');
        $this->mock(AiService::class, fn ($mock) => $mock->shouldReceive('runAgent')->andReturn(null));

        // The API call succeeds and reports that the store answered 403.
        Http::fake([
            'api.scrapfly.io/*' => Http::response(['result' => ['content' => '<html><title>Access denied</title></html>', 'status_code' => 403]]),
            '*' => Http::response('<html><title>Access denied</title></html>', 403),
        ]);

        $target = 'https://shop.example.com/widget';
        $url = $this->url('scrapfly', $target);
        $result = ScrapeUrl::new($target)->setSendUiNotifications(false)->scrape(['store' => $url->store, 'use_cache' => false]);

        AiConfigHealer::new()->heal($url, $result);

        $this->assertNotNull($url->store->fresh()->getAiHealFailedAt());
    }

    private function configure(string $providerKey): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'ai' => [
                'enabled' => true,
                'default_provider_id' => 'p1',
                'providers' => [[
                    'id' => 'p1', 'name' => 'Local', 'type' => 'ollama',
                    'base_url' => 'http://ai.example:11434', 'model' => 'm',
                ]],
            ],
        ]);
        ScraperProviderInstance::factory()->type($providerKey)->enabled()->create([
            'key' => $providerKey,
            'name' => resolve(ScraperProviderRegistry::class)->type($providerKey)?->typeLabel(),
            'settings' => ['api_key' => Crypt::encryptString('provider-key-1')],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
    }

    private function url(string $providerKey, string $target): Url
    {
        $store = Store::factory()->create([
            'domains' => [['domain' => (string) parse_url($target, PHP_URL_HOST)]],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => [
                'scraper_service' => $providerKey,
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD'],
            ],
        ]);

        return Url::factory()->for($store)->create(['url' => $target]);
    }
}
