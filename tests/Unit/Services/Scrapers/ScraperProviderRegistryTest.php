<?php

namespace Tests\Unit\Services\Scrapers;

use App\Models\ScraperProviderInstance;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\Providers\ScraperProviderUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Jez500\WebScraperForLaravel\WebScraperHttp;
use Tests\Fakes\FakeScraperProvider;
use Tests\TestCase;

class ReservedKeyProvider extends FakeScraperProvider
{
    public function typeKey(): string
    {
        return 'http';
    }
}

class SecretFakeProvider extends FakeScraperProvider
{
    public function secretFields(): array
    {
        return ['api_key'];
    }
}

class ScraperProviderRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected ScraperProviderRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registry = app(ScraperProviderRegistry::class);
    }

    /**
     * Create or update the fake_provider instance.
     *
     * @param  array<string, mixed>  $settings
     */
    private function setProviderSettings(array $settings): void
    {
        ScraperProviderInstance::query()->updateOrCreate(['key' => 'fake_provider'], [
            'type' => 'fake_provider',
            'name' => 'Fake provider',
            'enabled' => (bool) ($settings['enabled'] ?? false),
            'settings' => array_diff_key($settings, ['enabled' => true]),
        ]);
    }

    /**
     * A provider bound to an unsaved instance with $settings.
     *
     * @param  array<string, mixed>  $settings
     */
    private function bind(FakeScraperProvider $provider, array $settings): FakeScraperProvider
    {
        return $provider->bindInstance(new ScraperProviderInstance([
            'key' => 'fake_provider',
            'type' => 'fake_provider',
            'name' => 'Fake provider',
            'enabled' => (bool) ($settings['enabled'] ?? false),
            'settings' => array_diff_key($settings, ['enabled' => true]),
        ]));
    }

    public function test_it_registers_and_returns_a_provider(): void
    {
        $this->registry->register(FakeScraperProvider::class);
        $this->setProviderSettings([]);

        $this->assertTrue($this->registry->has('fake_provider'));
        $this->assertInstanceOf(FakeScraperProvider::class, $this->registry->get('fake_provider'));
        $this->assertSame($this->registry->type('fake_provider'), $this->registry->type('fake_provider'));
        $this->assertArrayHasKey('fake_provider', $this->registry->types());
    }

    public function test_it_refuses_a_reserved_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->registry->register(ReservedKeyProvider::class);
    }

    public function test_it_refuses_a_duplicate_key(): void
    {
        $this->registry->register(FakeScraperProvider::class);

        $this->expectException(InvalidArgumentException::class);

        $this->registry->register(FakeScraperProvider::class);
    }

    public function test_it_lists_only_enabled_providers(): void
    {
        $this->registry->register(FakeScraperProvider::class);

        $this->setProviderSettings(['enabled' => false]);
        $this->assertSame([], $this->registry->enabled());

        $this->setProviderSettings(['enabled' => true]);
        $this->assertArrayHasKey('fake_provider', $this->registry->enabled());
    }

    public function test_web_scraper_make_returns_the_provider_scraper_when_enabled(): void
    {
        $this->registry->register(FakeScraperProvider::class);
        $this->setProviderSettings(['enabled' => true]);
        $type = $this->registry->type('fake_provider');
        $this->assertInstanceOf(FakeScraperProvider::class, $type);
        $type->scraper = WebScraper::make('fake');

        $this->assertSame($this->registry->get('fake_provider')->makeScraper(), WebScraper::make('fake_provider'));
    }

    public function test_web_scraper_make_throws_when_the_provider_is_not_enabled(): void
    {
        $this->registry->register(FakeScraperProvider::class);
        $this->setProviderSettings(['enabled' => false]);

        $this->expectException(ScraperProviderUnavailableException::class);
        $this->expectExceptionMessage('Scraper provider "fake_provider" is not enabled');

        WebScraper::make('fake_provider');
    }

    public function test_web_scraper_make_still_resolves_http_and_api(): void
    {
        $this->assertInstanceOf(WebScraperHttp::class, WebScraper::make('http'));
        $this->assertInstanceOf(WebScraperApi::class, WebScraper::make('api'));
    }

    public function test_provider_settings_decrypt_secret_fields(): void
    {
        $provider = $this->bind(app(SecretFakeProvider::class), ['api_key' => Crypt::encryptString('k')]);

        $this->assertSame('k', $provider->setting('api_key'));
    }

    public function test_a_non_string_stored_secret_yields_null(): void
    {
        $provider = $this->bind(new SecretFakeProvider, ['enabled' => true, 'api_key' => ['not', 'a', 'string']]);

        $this->assertNull($provider->settings()['api_key']);
    }
}
