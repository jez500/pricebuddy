<?php

namespace Tests\Feature\Stores;

use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\Store;
use App\Models\User;
use App\Services\AiConfigHealer;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Filament\Forms\Components\Radio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fakes\FakeScraperProvider;
use Tests\TestCase;

class ScraperProviderStoreTest extends TestCase
{
    use RefreshDatabase;

    private const string PROVIDER = 'fake_provider';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $registry = new ScraperProviderRegistry;
        $registry->register(FakeScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);

        $this->setProviderEnabled(true);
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

    private function store(string $service = 'http'): Store
    {
        return Store::factory()->create([
            'settings' => [
                'scraper_service' => $service,
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'EUR'],
            ],
        ]);
    }

    private function actingAsAdmin(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    private function actingAsUser(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function withApiToken(User $user): void
    {
        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('test-token')->plainTextToken]);
    }

    private function editStore(Store $store): Testable
    {
        return Livewire::test(EditStore::class, ['record' => $store->getKey()]);
    }

    private function scraperRadio(Testable $livewire): Radio
    {
        $radio = $livewire->instance()->form->getComponent('data.settings.scraper_service');
        $this->assertInstanceOf(Radio::class, $radio);

        return $radio;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function importJson(array $settings): string
    {
        return (string) json_encode([
            'name' => 'Imported',
            'domains' => [['domain' => 'imported.example']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'h1'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => $settings,
        ]);
    }

    public function test_store_form_offers_enabled_providers(): void
    {
        $this->actingAsAdmin();

        $options = $this->scraperRadio($this->editStore($this->store()))->getOptions();

        $this->assertArrayHasKey('http', $options);
        $this->assertArrayHasKey('api', $options);
        $this->assertSame('Fake provider', $options[self::PROVIDER]);
    }

    public function test_store_form_keeps_a_disabled_provider_as_the_current_value(): void
    {
        $this->actingAsAdmin();
        $this->setProviderEnabled(false);
        $store = $this->store(self::PROVIDER);

        $livewire = $this->editStore($store);
        $this->assertSame('Fake provider (not enabled)', $this->scraperRadio($livewire)->getOptions()[self::PROVIDER]);

        $livewire
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('Renamed', $store->name);
        $this->assertSame(self::PROVIDER, $store->scraper_service);
    }

    public function test_api_update_rejects_an_unregistered_key(): void
    {
        $this->withApiToken(User::factory()->admin()->create());
        $store = $this->store();

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service' => 'nope']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service']);
    }

    public function test_api_update_accepts_a_registered_but_disabled_key_for_an_admin(): void
    {
        $this->setProviderEnabled(false);
        $this->withApiToken(User::factory()->admin()->create());
        $store = $this->store();

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service' => self::PROVIDER]])
            ->assertOk();

        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_non_admin_cannot_move_a_store_to_a_billed_provider(): void
    {
        $this->actingAsUser();
        $store = $this->store();

        $livewire = $this->editStore($store);
        $radio = $this->scraperRadio($livewire);
        $this->assertTrue($radio->isOptionDisabled(self::PROVIDER, 'Fake provider'));
        $this->assertFalse($radio->isOptionDisabled('api', 'Browser based request'));

        $livewire
            ->fillForm(['settings.scraper_service' => self::PROVIDER])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('http', $store->fresh()->scraper_service);
    }

    public function test_non_admin_api_update_keeps_the_billed_provider(): void
    {
        $this->withApiToken(User::factory()->create());
        $store = $this->store(self::PROVIDER);

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service' => 'http']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service' => 'Only an admin can change a paid scraper provider.']);

        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_non_admin_model_save_keeps_the_billed_provider(): void
    {
        $store = $this->store(self::PROVIDER);
        $this->actingAsUser();

        $store->update(['settings' => array_merge($store->settings, ['scraper_service' => 'http'])]);

        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_non_admin_cannot_create_a_store_on_a_billed_provider(): void
    {
        $this->actingAsUser();

        $this->assertSame('http', $this->store(self::PROVIDER)->fresh()->scraper_service);
    }

    public function test_non_admin_can_edit_other_fields_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER);
        $this->actingAsUser();

        $this->editStore($store)
            ->fillForm(['name' => 'Renamed', 'settings.scraper_service_settings' => 'country=de'])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('Renamed', $store->name);
        $this->assertSame('country=de', $store->settings['scraper_service_settings']);
        $this->assertSame(self::PROVIDER, $store->scraper_service);

        $this->withApiToken(User::factory()->create());
        $this->putJson("/api/stores/{$store->id}", ['name' => 'Via API', 'settings' => ['scraper_service' => self::PROVIDER]])
            ->assertOk();

        $this->assertSame('Via API', $store->fresh()->name);
        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_admin_can_move_a_store_to_a_billed_provider(): void
    {
        $this->actingAsAdmin();
        $store = $this->store();

        $livewire = $this->editStore($store);
        $this->assertFalse($this->scraperRadio($livewire)->isOptionDisabled(self::PROVIDER, 'Fake provider'));

        $livewire
            ->fillForm(['settings.scraper_service' => self::PROVIDER])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);

        $this->withApiToken(User::factory()->admin()->create());
        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service' => 'http']])
            ->assertOk();

        $this->assertSame('http', $store->fresh()->scraper_service);
    }

    public function test_queue_context_can_change_the_billed_provider(): void
    {
        $this->assertGuest();
        $store = $this->store();

        $store->update(['settings' => array_merge($store->settings, ['scraper_service' => self::PROVIDER])]);

        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_import_of_a_store_with_a_disabled_provider_warns_and_keeps_the_key(): void
    {
        $this->actingAsAdmin();
        $this->setProviderEnabled(false);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => self::PROVIDER])])
            ->assertHasNoActionErrors()
            ->assertNotified('The scraper provider Fake provider is not enabled. Turn it on in the settings to scrape this store.');

        $this->assertSame(self::PROVIDER, Store::query()->where('name', 'Imported')->firstOrFail()->scraper_service);
    }

    public function test_import_rejects_an_unregistered_key(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'nope'])])
            ->assertHasActionErrors(['json']);
    }

    public function test_import_by_a_non_admin_cannot_set_a_billed_provider(): void
    {
        $this->actingAsUser();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => self::PROVIDER])])
            ->assertHasNoActionErrors();

        $this->assertSame('http', Store::query()->where('name', 'Imported')->firstOrFail()->scraper_service);
    }

    public function test_stores_table_renders_a_provider_store(): void
    {
        $this->actingAsAdmin();
        $store = $this->store(self::PROVIDER);

        Livewire::test(ListStores::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$store]);
    }

    public function test_healer_does_not_switch_a_provider_store_to_the_browser(): void
    {
        $preview = ['fields' => ['price' => ['type' => 'selector', 'value' => '#pr']], 'usedBrowser' => true];

        $providerStore = $this->store(self::PROVIDER);
        AiConfigHealer::new()->applyPreviewToStore($providerStore, $preview);
        $this->assertSame(self::PROVIDER, $providerStore->scraper_service);

        $httpStore = $this->store();
        AiConfigHealer::new()->applyPreviewToStore($httpStore, $preview);
        $this->assertSame('api', $httpStore->scraper_service);
    }

    public function test_applying_a_heal_preview_in_the_form_keeps_the_provider(): void
    {
        $this->actingAsAdmin();
        $preview = ['fields' => ['price' => ['type' => 'selector', 'value' => '#pr']], 'usedBrowser' => true];

        $this->editStore($this->store(self::PROVIDER))
            ->set('healPreview', $preview)
            ->call('applySelfHeal')
            ->assertFormSet(['settings.scraper_service' => self::PROVIDER, 'scrape_strategy.price.value' => '#pr']);

        $this->editStore($this->store())
            ->set('healPreview', $preview)
            ->call('applySelfHeal')
            ->assertFormSet(['settings.scraper_service' => 'api']);
    }
}
