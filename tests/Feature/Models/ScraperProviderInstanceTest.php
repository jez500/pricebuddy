<?php

namespace Tests\Feature\Models;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScraperProviderInstanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_key_is_the_type_key_when_unused(): void
    {
        $this->assertSame('scrapingbee', ScraperProviderInstance::nextKeyFor('scrapingbee'));
    }

    public function test_next_key_counts_up_from_two(): void
    {
        ScraperProviderInstance::factory()->type('custom_fetch_api')->create(['key' => 'custom_fetch_api']);
        ScraperProviderInstance::factory()->type('custom_fetch_api')->create(['key' => 'custom_fetch_api_2']);

        $this->assertSame('custom_fetch_api_3', ScraperProviderInstance::nextKeyFor('custom_fetch_api'));
    }

    public function test_store_count_counts_stores_using_the_key(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $instance = ScraperProviderInstance::factory()->create(['key' => 'custom_proxy']);
        Store::factory()->count(2)->create(['settings' => ['scraper_service' => 'custom_proxy']]);
        Store::factory()->create(['settings' => ['scraper_service' => 'http']]);

        $this->assertSame(2, $instance->storeCount());
    }
}
