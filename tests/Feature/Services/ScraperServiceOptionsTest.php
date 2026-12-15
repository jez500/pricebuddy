<?php

namespace Tests\Feature\Services;

use App\Models\ScraperProviderInstance;
use App\Models\User;
use App\Services\Helpers\ScraperServiceOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class ScraperServiceOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_options_label_instances_by_name(): void
    {
        ScraperProviderInstance::factory()->type('custom_proxy')->enabled()->create(['key' => 'home', 'name' => 'Home proxy', 'settings' => ['host' => 'p.example', 'port' => '8080']]);

        $this->assertSame('Home proxy', ScraperServiceOptions::options()['home']);
        $this->assertStringStartsWith('Custom proxy.', ScraperServiceOptions::descriptions()['home']);
    }

    public function test_a_disabled_current_instance_is_labelled_not_enabled(): void
    {
        ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'home', 'name' => 'Home proxy', 'enabled' => false]);

        $this->assertArrayNotHasKey('home', ScraperServiceOptions::options());
        $this->assertSame('Home proxy (not enabled)', ScraperServiceOptions::options('home')['home']);
    }

    public function test_a_non_admin_cannot_pick_a_paid_second_instance(): void
    {
        ScraperProviderInstance::factory()->type('scrapingbee')->enabled()->create(['key' => 'scrapingbee_2', 'settings' => ['api_key' => Crypt::encryptString('k')]]);

        $this->assertContains('scrapingbee_2', ScraperServiceOptions::disabledFor(User::factory()->create()));
    }
}
