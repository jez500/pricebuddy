<?php

namespace Tests\Feature\Services;

use App\Models\ScraperProviderInstance;
use App\Services\Scrapers\Providers\Presets\CustomProxyProvider;
use App\Services\Scrapers\Providers\Presets\ScrapingBeeProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScraperProviderInstancesTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_the_type_bound_to_the_instance(): void
    {
        ScraperProviderInstance::factory()->type('scrapingbee')->create(['key' => 'scrapingbee_2', 'name' => 'Bee AU']);

        $provider = resolve(ScraperProviderRegistry::class)->get('scrapingbee_2');

        $this->assertInstanceOf(ScrapingBeeProvider::class, $provider);
        $this->assertSame('scrapingbee_2', $provider->key());
        $this->assertSame('scrapingbee', $provider->typeKey());
        $this->assertSame('Bee AU', $provider->label());
    }

    public function test_two_instances_of_one_type_keep_their_own_settings(): void
    {
        ScraperProviderInstance::factory()->type('custom_fetch_api')->enabled()->create(['key' => 'a', 'settings' => ['endpoint' => 'https://a.example/fetch', 'auth_type' => 'none']]);
        ScraperProviderInstance::factory()->type('custom_fetch_api')->enabled()->create(['key' => 'b', 'settings' => ['endpoint' => 'https://b.example/fetch', 'auth_type' => 'none']]);

        $registry = resolve(ScraperProviderRegistry::class);

        $this->assertSame('https://a.example/fetch', $registry->get('a')->endpoint());
        $this->assertSame('https://b.example/fetch', $registry->get('b')->endpoint());
    }

    public function test_an_instance_of_an_unregistered_type_is_left_out(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'gone', 'type' => 'removed_type']);

        $this->assertNull(resolve(ScraperProviderRegistry::class)->get('gone'));
        $this->assertArrayNotHasKey('gone', resolve(ScraperProviderRegistry::class)->all());
    }

    public function test_enabled_lists_only_enabled_and_configured_instances(): void
    {
        ScraperProviderInstance::factory()->type('custom_proxy')->enabled()->create(['key' => 'on', 'settings' => ['host' => 'p.example', 'port' => '8080']]);
        ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'off', 'settings' => ['host' => 'p.example', 'port' => '8080']]);

        $this->assertSame(['on'], array_keys(resolve(ScraperProviderRegistry::class)->enabled()));
    }

    public function test_all_is_keyed_by_instance_key_and_sorted_by_name(): void
    {
        ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'zeta', 'name' => 'Beta proxy']);
        ScraperProviderInstance::factory()->type('scrapingbee')->create(['key' => 'alpha', 'name' => 'Zulu bee']);
        ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'mid', 'name' => 'Alpha proxy']);

        $registry = resolve(ScraperProviderRegistry::class);

        $this->assertSame(['mid', 'zeta', 'alpha'], array_keys($registry->all()));
        $this->assertTrue($registry->has('zeta'));
        $this->assertFalse($registry->has('custom_proxy'));
    }

    public function test_types_lists_the_registered_types_unbound(): void
    {
        $registry = resolve(ScraperProviderRegistry::class);

        $this->assertSame(
            ['custom_fetch_api', 'custom_proxy', 'scrapingbee', 'zenrows', 'scraperapi', 'scrapfly', 'firecrawl', 'contextdev', 'scavio'],
            array_keys($registry->types()),
        );
        $this->assertInstanceOf(CustomProxyProvider::class, $registry->type('custom_proxy'));
        $this->assertNull($registry->type('custom_proxy')->instance());
        $this->assertSame('custom_proxy', $registry->type('custom_proxy')->key());
        $this->assertSame('Custom proxy', $registry->type('custom_proxy')->label());
        $this->assertFalse($registry->type('custom_proxy')->isEnabled());
        $this->assertNull($registry->type('removed_type'));
    }

    public function test_binding_does_not_change_the_registered_type(): void
    {
        ScraperProviderInstance::factory()->type('scrapingbee')->enabled()->create(['key' => 'bee', 'settings' => ['api_key' => Crypt::encryptString('k')]]);

        $registry = resolve(ScraperProviderRegistry::class);
        $bound = $registry->get('bee');

        $this->assertNotSame($registry->type('scrapingbee'), $bound);
        $this->assertSame('bee', $bound->instance()->key);
        $this->assertNull($registry->type('scrapingbee')->instance());
        $this->assertSame('k', $bound->setting('api_key'));
    }

    public function test_get_does_not_query_for_a_built_in_service(): void
    {
        DB::enableQueryLog();

        $this->assertNull(resolve(ScraperProviderRegistry::class)->get('http'));
        $this->assertNull(resolve(ScraperProviderRegistry::class)->get('api'));
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_create_with_next_key_retries_when_a_concurrent_create_takes_the_key(): void
    {
        $raced = false;
        ScraperProviderInstance::creating(function (ScraperProviderInstance $instance) use (&$raced): void {
            if (! $raced) {
                $raced = true;
                DB::table('scraper_provider_instances')->insert([
                    'key' => $instance->key,
                    'type' => 'scrapingbee',
                    'name' => 'Other admin',
                    'enabled' => false,
                    'settings' => '[]',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $instance = ScraperProviderInstance::createWithNextKey('scrapingbee', ['name' => 'Bee AU', 'enabled' => false, 'settings' => []]);

        $this->assertSame('scrapingbee_2', $instance->key);
        $this->assertSame(['scrapingbee', 'scrapingbee_2'], ScraperProviderInstance::orderBy('key')->pluck('key')->all());
    }

    public function test_create_with_next_key_does_not_retry_a_duplicate_name(): void
    {
        ScraperProviderInstance::factory()->type('scrapingbee')->create(['name' => 'Bee']);

        $this->expectException(UniqueConstraintViolationException::class);

        ScraperProviderInstance::createWithNextKey('scrapingbee', ['name' => 'Bee', 'enabled' => false, 'settings' => []]);
    }

    public function test_the_registry_reads_the_table_on_each_call(): void
    {
        $registry = resolve(ScraperProviderRegistry::class);
        $this->assertNull($registry->get('later'));

        ScraperProviderInstance::factory()->type('custom_proxy')->enabled()->create(['key' => 'later', 'settings' => ['host' => 'p.example', 'port' => '8080']]);

        $this->assertTrue($registry->get('later')->isEnabled());

        ScraperProviderInstance::query()->where('key', 'later')->update(['enabled' => false]);

        $this->assertFalse($registry->get('later')->isEnabled());
    }
}
