<?php

namespace Tests\Feature\Migrations;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Services\Helpers\SettingsHelper;
use App\Settings\AppSettings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;
use Spatie\LaravelSettings\SettingsContainer;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;
use Tests\TestCase;

class MoveScraperProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_14_000001_move_scraper_provider_settings_to_instances.php');
        $migration->up();
    }

    public function test_each_provider_block_becomes_an_instance_with_its_old_key(): void
    {
        $cipher = Crypt::encryptString('bee-key');
        SettingsHelper::setSetting('integrated_services', [
            'searxng' => ['url' => 'https://s.example'],
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => true, 'api_key' => $cipher],
                'custom_proxy' => ['enabled' => false, 'host' => 'p.example', 'port' => '8080'],
            ],
        ]);

        $this->runMigration();

        $bee = ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail();
        $this->assertSame('scrapingbee', $bee->type);
        $this->assertSame('ScrapingBee', $bee->name);
        $this->assertTrue($bee->enabled);
        $this->assertSame($cipher, $bee->settings['api_key']);
        $this->assertArrayNotHasKey('enabled', $bee->settings);
        $this->assertFalse(ScraperProviderInstance::where('key', 'custom_proxy')->firstOrFail()->enabled);
        $this->assertSame(['searxng' => ['url' => 'https://s.example']], SettingsHelper::getSetting('integrated_services'));
    }

    public function test_a_block_of_an_unregistered_type_is_skipped(): void
    {
        Log::spy();
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'removed_type' => ['enabled' => true, 'api_key' => 'x'],
            ],
        ]);

        $this->runMigration();

        $this->assertSame(0, ScraperProviderInstance::count());
        Log::shouldHaveReceived('warning')->once();
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
    }

    public function test_it_runs_when_no_provider_was_ever_saved(): void
    {
        SettingsHelper::setSetting('integrated_services', []);

        $this->runMigration();

        $this->assertSame(0, ScraperProviderInstance::count());
    }

    public function test_it_does_not_duplicate_an_identical_existing_instance(): void
    {
        $apiKey = Crypt::encryptString('x');
        ScraperProviderInstance::factory()->create([
            'key' => 'scrapingbee',
            'type' => 'scrapingbee',
            'name' => 'ScrapingBee',
            'enabled' => true,
            'settings' => ['api_key' => $apiKey],
        ]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => true, 'api_key' => $apiKey],
            ],
        ]);

        $this->runMigration();

        $this->assertSame(1, ScraperProviderInstance::count());
        $this->assertSame($apiKey, ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->settings['api_key']);
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
    }

    public function test_a_conflicting_existing_instance_preserves_both_configurations(): void
    {
        $legacyApiKey = Crypt::encryptString('legacy-key');
        $instanceApiKey = Crypt::encryptString('instance-key');
        ScraperProviderInstance::factory()->create([
            'key' => 'scrapingbee',
            'type' => 'scrapingbee',
            'name' => 'ScrapingBee',
            'enabled' => true,
            'settings' => ['api_key' => $instanceApiKey],
        ]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => true, 'api_key' => $legacyApiKey],
            ],
        ]);

        try {
            $this->runMigration();
            $this->fail('A conflicting populated instance must stop the migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('conflicts with its legacy settings', $exception->getMessage());
        }

        $this->assertSame($instanceApiKey, ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->settings['api_key']);
        $this->assertSame(
            $legacyApiKey,
            SettingsHelper::getSetting('integrated_services')['scraper_providers']['scrapingbee']['api_key'],
        );
    }

    public function test_a_disabled_unconfigured_unused_block_is_skipped(): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => false],
                'custom_proxy' => ['enabled' => false, 'host' => '', 'port' => ''],
            ],
        ]);

        $this->runMigration();

        $this->assertSame(0, ScraperProviderInstance::count());
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
    }

    public function test_a_disabled_but_configured_block_is_kept(): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => false, 'api_key' => Crypt::encryptString('bee-key')],
            ],
        ]);

        $this->runMigration();

        $this->assertFalse(ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->enabled);
    }

    public function test_a_disabled_block_with_an_undecryptable_secret_is_kept(): void
    {
        $settings = ['endpoint' => 'https://fetch.example/read', 'api_key' => 'not-valid-ciphertext'];
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'custom_fetch_api' => ['enabled' => false, ...$settings],
            ],
        ]);

        $this->runMigration();

        $row = ScraperProviderInstance::where('key', 'custom_fetch_api')->firstOrFail();
        $this->assertFalse($row->enabled);
        $this->assertEquals($settings, $row->settings);
    }

    public function test_a_store_on_a_type_key_gets_a_row_when_no_block_was_ever_saved(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        $services = ['searxng' => ['url' => 'https://s.example']];
        SettingsHelper::setSetting('integrated_services', $services);

        $this->runMigration();

        $this->assertFalse(ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->enabled);
        $this->assertSame($services, SettingsHelper::getSetting('integrated_services'));
    }

    public function test_a_disabled_unconfigured_block_that_a_store_uses_is_kept(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => false],
                'zenrows' => ['enabled' => false],
            ],
        ]);

        $this->runMigration();

        $this->assertSame(['scrapingbee'], ScraperProviderInstance::pluck('key')->all());
    }

    public function test_it_leaves_other_integrations_alone_when_there_is_no_provider_block(): void
    {
        $services = ['searxng' => ['url' => 'https://s.example']];
        SettingsHelper::setSetting('integrated_services', $services);

        $this->runMigration();

        $this->assertSame($services, SettingsHelper::getSetting('integrated_services'));
        $this->assertSame(0, ScraperProviderInstance::count());
    }

    public function test_a_store_on_a_type_key_without_a_block_gets_a_disabled_row(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['custom_proxy' => ['enabled' => false]],
        ]);

        $this->runMigration();

        $row = ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail();
        $this->assertSame('scrapingbee', $row->type);
        $this->assertSame('ScrapingBee', $row->name);
        $this->assertFalse($row->enabled);
        $this->assertEmpty($row->settings);
        $this->assertSame(1, ScraperProviderInstance::count());
    }

    public function test_a_settings_read_failure_aborts_before_creating_store_placeholders(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        config(['settings.repositories.database.table' => 'unavailable_settings']);
        $readFailed = false;

        try {
            $this->runMigration();
        } catch (QueryException) {
            // A missing authoritative settings table must stop migration before placeholder creation.
            $readFailed = true;
        }

        $this->assertTrue($readFailed, 'The migration must propagate authoritative settings read failures.');
        $this->assertSame(0, ScraperProviderInstance::count());
    }

    public function test_a_retry_reconciles_a_placeholder_with_legacy_provider_settings(): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => true, 'api_key' => Crypt::encryptString('bee-key')],
            ],
        ]);
        ScraperProviderInstance::factory()->create([
            'key' => 'scrapingbee',
            'type' => 'scrapingbee',
            'name' => 'ScrapingBee',
            'enabled' => false,
            'settings' => [],
        ]);

        $this->runMigration();

        $instance = ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail();
        $this->assertTrue($instance->enabled);
        $this->assertSame('bee-key', Crypt::decryptString($instance->settings['api_key']));
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
    }

    public function test_migration_uses_current_settings_and_preserves_unrelated_integrations(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        SettingsHelper::setSetting('integrated_services', [
            'searxng' => ['url' => 'https://old-search.example'],
        ]);

        config(['settings.cache.enabled' => true, 'cache.default' => 'array']);
        app()->forgetInstance(SettingsCacheFactory::class);
        app(SettingsContainer::class)->registerBindings();
        app()->forgetScopedInstances();
        app()->forgetInstance(AppSettings::class);
        $staleSettings = AppSettings::new();
        app(SettingsCacheFactory::class)->build(AppSettings::repository())->put($staleSettings);

        $apiKey = Crypt::encryptString('bee-key');
        app(SettingsMigrator::class)->update('app.integrated_services', function (mixed $services) use ($apiKey): mixed {
            $services->searxng = ['url' => 'https://current-search.example'];
            $services->scraper_providers = [
                'scrapingbee' => ['enabled' => true, 'api_key' => $apiKey],
            ];

            return $services;
        });
        app()->forgetScopedInstances();
        SettingsHelper::$settings = null;

        $this->runMigration();

        $services = SettingsHelper::getSetting('integrated_services');
        $this->assertSame(['url' => 'https://current-search.example'], $services['searxng']);
        $this->assertArrayNotHasKey('scraper_providers', $services);
        $this->assertTrue(ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->enabled);
        $this->assertSame(1, ScraperProviderInstance::count());
    }

    public function test_a_confirmed_stale_cache_entry_is_fatal_when_settings_caching_is_disabled(): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['scrapingbee' => ['enabled' => true]],
        ]);
        SettingsHelper::$settings = null;
        $staleSettings = AppSettings::new();
        $cacheRepository = \Mockery::mock();
        $cacheRepository->shouldReceive('deleteMultiple')->twice()->andReturn(false);
        $cacheRepository->shouldReceive('get')
            ->twice()
            ->with('settings.'.AppSettings::class)
            ->andReturn(serialize($staleSettings));

        config(['settings.cache.enabled' => false]);
        app()->forgetInstance(SettingsCacheFactory::class);
        Cache::shouldReceive('store')->times(4)->with(null)->andReturn($cacheRepository);

        try {
            $this->runMigration();
            $this->fail('A confirmed stale cache entry must not be treated as a best-effort cache error.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Settings cache still contains', $exception->getMessage());
        }
    }

    public function test_stores_on_http_api_or_unregistered_values_create_no_row(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'http']]);
        Store::factory()->create(['settings' => ['scraper_service' => 'api']]);
        Store::factory()->create(['settings' => ['scraper_service' => 'nope']]);
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => []]);

        $this->runMigration();

        $this->assertSame(0, ScraperProviderInstance::count());
    }

    public function test_a_block_created_row_is_not_duplicated_by_the_store_pass(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['scrapingbee' => ['enabled' => true, 'api_key' => Crypt::encryptString('k')]],
        ]);

        $this->runMigration();

        $this->assertSame(1, ScraperProviderInstance::where('key', 'scrapingbee')->count());
        $this->assertTrue(ScraperProviderInstance::where('key', 'scrapingbee')->firstOrFail()->enabled);
    }

    public function test_it_adds_public_url_before_updating_integrated_services(): void
    {
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => []]);
        DB::table('settings')->where('group', 'app')->where('name', 'public_url')->delete();

        $this->runMigration();

        $this->assertDatabaseHas('settings', ['group' => 'app', 'name' => 'public_url']);
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
    }

    public function test_it_preserves_public_url_if_another_migrator_already_added_it(): void
    {
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => []]);
        SettingsHelper::setSetting('public_url', 'https://pricebuddy.example.com');

        $this->runMigration();

        $this->assertSame('https://pricebuddy.example.com', AppSettings::new()->public_url);
    }

    public function test_it_migrates_a_locked_integrated_services_setting_without_unlocking_it(): void
    {
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => ['scrapingbee' => ['enabled' => true]],
        ]);
        DB::table('settings')
            ->where('group', 'app')
            ->where('name', 'integrated_services')
            ->update(['locked' => true]);
        SettingsHelper::$settings = null;

        $this->runMigration();

        $this->assertTrue(AppSettings::new()->isLocked('integrated_services'));
        $this->assertArrayNotHasKey('scraper_providers', SettingsHelper::getSetting('integrated_services'));
        $this->assertDatabaseHas('scraper_provider_instances', ['key' => 'scrapingbee']);
    }

    public function test_an_unavailable_cache_does_not_block_migration_when_settings_caching_is_disabled(): void
    {
        $services = ['searxng' => ['url' => 'https://s.example']];
        SettingsHelper::setSetting('integrated_services', $services);
        $cacheRepository = \Mockery::mock();
        $cacheRepository->shouldReceive('deleteMultiple')
            ->twice()
            ->andThrow(new \RuntimeException('Cache store unavailable'));

        config(['settings.cache.enabled' => false]);
        app()->forgetInstance(SettingsCacheFactory::class);
        Cache::shouldReceive('store')->twice()->with(null)->andReturn($cacheRepository);

        $this->runMigration();

        $this->assertSame($services, SettingsHelper::getSetting('integrated_services'));
    }

    public function test_cache_failure_before_transfer_leaves_no_provider_rows(): void
    {
        Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee']]);
        SettingsHelper::setSetting('integrated_services', [
            'scraper_providers' => [
                'scrapingbee' => ['enabled' => true, 'api_key' => Crypt::encryptString('bee-key')],
            ],
        ]);

        $cacheRepository = \Mockery::mock();
        $cacheRepository->shouldReceive('deleteMultiple')
            ->once()
            ->andThrow(new \RuntimeException('Cache store unavailable'));

        config(['settings.cache.enabled' => true]);
        app()->forgetInstance(SettingsCacheFactory::class);
        Cache::shouldReceive('store')->once()->with(null)->andReturn($cacheRepository);

        try {
            $this->runMigration();
            $this->fail('The migration should stop before creating provider rows when cache cleanup fails.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Settings cache invalidation failed', $exception->getMessage());
        }

        $this->assertSame(0, ScraperProviderInstance::count());
        $this->assertArrayHasKey(
            'scraper_providers',
            SettingsHelper::getSetting('integrated_services'),
        );
    }
}
