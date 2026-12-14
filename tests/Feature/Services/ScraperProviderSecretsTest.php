<?php

namespace Tests\Feature\Services;

use App\Models\Store;
use App\Services\Helpers\SettingsHelper;
use App\Services\ScrapeUrl;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * A provider key stored before an APP_KEY change cannot be decrypted. The scrape
 * error must say so, not that the provider is off.
 */
class ScraperProviderSecretsTest extends TestCase
{
    use RefreshDatabase;

    private const string TARGET = 'https://shop.example.com/widget';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        Store::query()->delete();

        // Encrypted with another APP_KEY, as after a key rotation.
        $otherKey = new Encrypter(random_bytes(32), 'aes-256-cbc');

        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['scrapingbee' => ['enabled' => true, 'api_key' => $otherKey->encryptString('old-key')]],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    public function test_an_undecryptable_key_asks_to_enter_the_key_again(): void
    {
        $store = Store::factory()->create([
            'domains' => [['domain' => 'shop.example.com']],
            'settings' => [
                'scraper_service' => 'scrapingbee',
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'USD'],
            ],
        ]);

        $result = ScrapeUrl::new(self::TARGET)->setSendUiNotifications(false)->scrape(['store' => $store, 'use_cache' => false]);

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertSame(
            __('The stored credentials of the scraper provider :provider could not be decrypted. Enter the API key again in the settings.', ['provider' => 'ScrapingBee']),
            $result['errors'][0]['message'],
        );
        Http::assertNothingSent();
    }
}
