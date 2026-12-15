<?php

namespace Tests\Feature\Services;

use App\Models\ScraperProviderInstance;
use App\Models\User;
use App\Services\Helpers\ScraperServiceOptions;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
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
        $registry = new ScraperProviderRegistry;
        $registry->register(FakeScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
        ScraperProviderInstance::factory()->type('fake_provider')->enabled()->create(['key' => 'fake_provider']);

        $this->assertTrue($registry->get('fake_provider')->isEnabled());

        // An admin turns the provider off in another process, such as the web server.
        ScraperProviderInstance::query()->where('key', 'fake_provider')->update(['enabled' => false]);
        $this->assertFalse($registry->get('fake_provider')->isEnabled(), 'the registry holds no old value');

        Event::dispatch(new JobProcessing('sync', Mockery::mock(Job::class)->shouldIgnoreMissing()));

        $this->assertFalse($registry->get('fake_provider')->isEnabled());
    }

    public function test_a_numeric_provider_key_stays_a_string(): void
    {
        $provider = new class extends FakeScraperProvider
        {
            public function typeKey(): string
            {
                return '123';
            }
        };

        $registry = new ScraperProviderRegistry;
        $registry->register($provider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
        ScraperProviderInstance::factory()->type('123')->create(['key' => '123']);

        $this->assertContains('123', ScraperServiceOptions::values());
        $this->assertSame(['123'], ScraperServiceOptions::disabledFor(User::factory()->make()));
        $this->assertTrue(ScraperServiceOptions::canScrapeWith(null, '123'));
    }
}
