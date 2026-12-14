<?php

namespace Tests\Feature\Services;

use App\Models\User;
use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\ScraperServiceOptions;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Once;
use Mockery;
use Tests\Fakes\FakeScraperProvider;
use Tests\TestCase;

class ScraperProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    public function test_a_queue_job_reads_the_current_provider_settings(): void
    {
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => ['fake_provider' => ['enabled' => true]]]);
        Cache::flush();
        Once::flush();

        $this->assertTrue(IntegrationHelper::getScraperProviderSettings('fake_provider')['enabled']);

        // An admin turns the provider off in another process, such as the web server.
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => ['fake_provider' => ['enabled' => false]]]);
        SettingsHelper::$settings = null;
        Cache::flush();
        $this->assertTrue(IntegrationHelper::getScraperProviderSettings('fake_provider')['enabled'], 'once() still holds the old value');

        Event::dispatch(new JobProcessing('sync', Mockery::mock(Job::class)->shouldIgnoreMissing()));

        $this->assertFalse(IntegrationHelper::getScraperProviderSettings('fake_provider')['enabled']);
    }

    public function test_a_numeric_provider_key_stays_a_string(): void
    {
        $provider = new class extends FakeScraperProvider
        {
            public function key(): string
            {
                return '123';
            }
        };

        $registry = new ScraperProviderRegistry;
        $registry->register($provider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);

        $this->assertContains('123', ScraperServiceOptions::values());
        $this->assertSame(['123'], ScraperServiceOptions::disabledFor(User::factory()->make()));
        $this->assertTrue(ScraperServiceOptions::canScrapeWith(null, '123'));
    }
}
