<?php

namespace Tests\Feature\Services;

use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\Store;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\CountingWebScraper;
use Tests\Fakes\FakeScraperProvider;
use Tests\TestCase;

class ScrapeUrlScraperProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string PROVIDER = 'fake_provider';

    private const string BODY = '<html><head><title>Widget</title></head><body><span class="price">$9.99</span></body></html>';

    private FakeScraperProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $registry = new ScraperProviderRegistry;
        $registry->register(FakeScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
        $this->app->forgetInstance('web_scraper');
        WebScraper::clearResolvedInstance('web_scraper');

        CountingWebScraper::$gets = 0;
        $provider = $registry->get(self::PROVIDER);
        $this->assertInstanceOf(FakeScraperProvider::class, $provider);
        $this->provider = $provider;
        $this->provider->scraper = (new CountingWebScraper)->withPage(self::BODY);

        $this->setProviderEnabled(true);
        SettingsHelper::setSetting('max_attempts_to_scrape', 3);
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    private function setProviderEnabled(bool $enabled): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [self::PROVIDER => ['enabled' => $enabled]],
        ]);
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
    }

    private function store(string $service = self::PROVIDER): Store
    {
        return Store::factory()->create([
            'domains' => [['domain' => 'example.com']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => [
                'scraper_service' => $service,
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'EUR'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function scrapeWith(Store $store): array
    {
        return ScrapeUrl::new('https://example.com/p')->setSendUiNotifications(false)->scrape(['store' => $store, 'use_cache' => false]);
    }

    public function test_it_scrapes_through_an_enabled_provider(): void
    {
        $result = $this->scrapeWith($this->store());

        $this->assertSame('Widget', $result['title']);
        $this->assertSame('$9.99', $result['price']);
    }

    public function test_a_billed_provider_makes_one_attempt(): void
    {
        $this->provider->scraper = (new CountingWebScraper)->withPage('<html></html>');

        $this->scrapeWith($this->store());

        $this->assertSame(1, CountingWebScraper::$gets);
    }

    public function test_a_free_provider_keeps_the_retries(): void
    {
        $this->provider->billed = false;
        $this->provider->scraper = (new CountingWebScraper)->withPage('<html></html>');

        $this->scrapeWith($this->store());

        $this->assertSame(3, CountingWebScraper::$gets);
    }

    /**
     * The one-attempt rule of a billed provider must not reach the built-in services.
     */
    #[DataProvider('builtInServices')]
    public function test_a_built_in_service_keeps_the_retries(string $service): void
    {
        WebScraper::shouldReceive('make')
            ->with($service)
            ->andReturnUsing(fn () => (new CountingWebScraper)->withPage('<html></html>'));

        $this->scrapeWith($this->store($service));

        $this->assertSame(3, CountingWebScraper::$gets);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function builtInServices(): array
    {
        return ['http' => ['http'], 'api' => ['api']];
    }

    public function test_a_disabled_provider_fails_with_a_readable_error(): void
    {
        $this->setProviderEnabled(false);

        $result = $this->scrapeWith($this->store());

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertSame('Scraper provider "fake_provider" is not enabled', $result['errors'][0]['message']);
        $this->assertSame(0, CountingWebScraper::$gets);
    }

    public function test_an_unregistered_provider_fails_with_a_readable_error(): void
    {
        $result = $this->scrapeWith($this->store('gone_provider'));

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertSame('Scraper provider "gone_provider" is not registered', $result['errors'][0]['message']);
    }

    public function test_an_unsupported_url_fails_without_a_request(): void
    {
        $this->provider->supports = false;

        $result = $this->scrapeWith($this->store());

        $this->assertTrue($result[ScrapeUrl::SCRAPE_FAILED_KEY]);
        $this->assertSame(__('This scraper provider cannot read this URL'), $result['errors'][0]['message']);
        $this->assertSame(0, CountingWebScraper::$gets);
    }

    public function test_the_provider_request_timeout_is_used(): void
    {
        $this->provider->timeout = 90;

        $scrapeUrl = ScrapeUrl::new('https://example.com/p')->setScraper(self::PROVIDER);

        $this->assertSame(90, $this->provider->scraper->getRequestTimeout());
        $this->assertNotNull($scrapeUrl);
    }

    public function test_a_lower_caller_timeout_wins_over_the_provider_timeout(): void
    {
        $this->provider->timeout = 90;

        ScrapeUrl::new('https://example.com/p')->setRequestTimeout(12)->setScraper(self::PROVIDER);

        $this->assertSame(12, $this->provider->scraper->getRequestTimeout());
    }

    public function test_a_higher_caller_timeout_keeps_the_provider_timeout(): void
    {
        $this->provider->timeout = 90;

        ScrapeUrl::new('https://example.com/p')->setRequestTimeout(120)->setScraper(self::PROVIDER);

        $this->assertSame(90, $this->provider->scraper->getRequestTimeout());
    }

    public function test_healing_is_disabled_for_a_provider_that_returns_no_html(): void
    {
        $this->provider->html = false;

        $this->assertTrue($this->store()->ai_self_healing_disabled);
    }

    public function test_healing_stays_available_for_a_provider_that_returns_html(): void
    {
        $this->assertFalse($this->store()->ai_self_healing_disabled);
    }

    public function test_edit_store_heal_preview_refuses_for_a_provider_that_returns_no_html(): void
    {
        $this->provider->html = false;
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditStore::class, ['record' => $this->store()->getKey()])
            ->call('previewSelfHeal', 'https://example.com/p')
            ->assertNotified(__('AI healing does not apply to this scraper provider, because it reads no page selectors.'))
            ->assertSet('healPreview', null);
    }
}
