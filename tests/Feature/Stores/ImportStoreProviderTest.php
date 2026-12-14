<?php

namespace Tests\Feature\Stores;

use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ImportStoreProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->actingAs(User::factory()->admin()->create());
    }

    private function warning(string $provider, string $type): string
    {
        return __('This install has no scraper provider :provider of type :type. The store was imported with the default scraper service. Ask an admin to pick a provider.', [
            'provider' => $provider,
            'type' => $type,
        ]);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $extra
     */
    private function importJson(array $settings, array $extra = []): string
    {
        return (string) json_encode([
            'name' => 'Imported',
            'domains' => [['domain' => 'imported.example']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'h1'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => $settings,
            ...$extra,
        ]);
    }

    private function importedStore(): Store
    {
        return Store::query()->where('name', 'Imported')->firstOrFail();
    }

    public function test_key_and_type_that_match_an_instance_are_kept(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee_2', 'type' => 'scrapingbee', 'name' => 'Bee two']);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'scrapingbee_2'], ['scraper_service_type' => 'scrapingbee'])])
            ->assertHasNoActionErrors()
            ->assertNotNotified($this->warning('scrapingbee_2', 'scrapingbee'));

        $store = $this->importedStore();
        $this->assertSame('scrapingbee_2', $store->scraper_service);
        $this->assertArrayNotHasKey('scraper_service_type', $store->getAttributes());
    }

    public function test_non_admin_import_onto_a_paid_instance_gets_http_and_the_billed_warning(): void
    {
        $this->actingAs(User::factory()->create());
        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee_2', 'type' => 'scrapingbee', 'name' => 'Bee two', 'enabled' => true]);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'scrapingbee_2'], ['scraper_service_type' => 'scrapingbee'])])
            ->assertHasNoActionErrors()
            ->assertNotified(__('Only an admin can put a store on the paid scraper provider :provider. The store was imported with the default scraper service. Ask an admin to change it.', ['provider' => 'Bee two']))
            ->assertNotNotified($this->warning('scrapingbee_2', 'scrapingbee'));

        $this->assertSame('http', $this->importedStore()->scraper_service);
    }

    public function test_key_whose_instance_has_another_type_falls_back_to_http(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee_2', 'type' => 'zenrows', 'name' => 'Not a bee']);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'scrapingbee_2'], ['scraper_service_type' => 'scrapingbee'])])
            ->assertHasNoActionErrors()
            ->assertNotified($this->warning('scrapingbee_2', 'scrapingbee'));

        $this->assertSame('http', $this->importedStore()->scraper_service);
    }

    public function test_unknown_key_falls_back_to_http_and_a_later_instance_does_not_change_it(): void
    {
        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'scrapingbee_7'], ['scraper_service_type' => 'scrapingbee'])])
            ->assertHasNoActionErrors()
            ->assertNotified($this->warning('scrapingbee_7', 'scrapingbee'));

        $this->assertSame('http', $this->importedStore()->scraper_service);

        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee_7', 'type' => 'scrapingbee', 'name' => 'Bee seven', 'enabled' => true]);

        $this->assertSame('http', $this->importedStore()->fresh()->scraper_service);
    }

    public function test_old_export_without_a_type_keeps_a_key_that_equals_its_type(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee', 'type' => 'scrapingbee', 'name' => 'ScrapingBee']);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'scrapingbee'])])
            ->assertHasNoActionErrors()
            ->assertNotNotified($this->warning('scrapingbee', __('unknown')));

        $this->assertSame('scrapingbee', $this->importedStore()->scraper_service);
    }

    public function test_old_export_without_a_type_does_not_keep_a_numbered_instance(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'custom_fetch_api_2', 'type' => 'custom_fetch_api', 'name' => 'Fetch two']);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'custom_fetch_api_2'])])
            ->assertHasNoActionErrors()
            ->assertNotified($this->warning('custom_fetch_api_2', __('unknown')));

        $this->assertSame('http', $this->importedStore()->scraper_service);
    }

    public function test_builtin_services_import_without_a_warning(): void
    {
        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'api'])])
            ->assertHasNoActionErrors();

        $this->assertSame('api', $this->importedStore()->scraper_service);
    }

    public function test_export_carries_the_type_and_no_secret(): void
    {
        $secret = 'plain-secret-value';
        $encrypted = Crypt::encryptString($secret);

        ScraperProviderInstance::factory()->create([
            'key' => 'home',
            'type' => 'custom_proxy',
            'name' => 'Home',
            'settings' => ['host' => 'proxy.example', 'password' => $secret, 'stored' => $encrypted],
        ]);
        $store = Store::factory()->create(['settings' => ['scraper_service' => 'home']]);
        $builtIn = Store::factory()->create(['settings' => ['scraper_service' => 'http']]);

        $html = html_entity_decode(view('filament.resources.store-resource.actions.share-store', ['record' => $store])->render());

        $this->assertStringContainsString('"scraper_service_type": "custom_proxy"', $html);
        $this->assertStringNotContainsString($secret, $html);
        $this->assertStringNotContainsString($encrypted, $html);
        $this->assertStringNotContainsString('proxy.example', $html);

        $builtInHtml = html_entity_decode(view('filament.resources.store-resource.actions.share-store', ['record' => $builtIn])->render());
        $this->assertStringNotContainsString('scraper_service_type', $builtInHtml);
    }
}
