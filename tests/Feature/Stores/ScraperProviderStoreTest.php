<?php

namespace Tests\Feature\Stores;

use App\Filament\Resources\ProductSourceResource\Pages\CreateProductSource;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\User;
use App\Services\AiConfigHealer;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\Presets\CustomFetchApiProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\CountingWebScraper;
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
        $this->app->forgetInstance('web_scraper');
        WebScraper::clearResolvedInstance('web_scraper');

        CountingWebScraper::$gets = 0;
        CountingWebScraper::$lastOptions = null;
        $provider = $registry->type(self::PROVIDER);
        $this->assertInstanceOf(FakeScraperProvider::class, $provider);
        $provider->scraper = (new CountingWebScraper)->setBody('<html><head><title>Widget</title></head><body><span class="price">$9.99</span></body></html>');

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
        ScraperProviderInstance::query()->updateOrCreate(
            ['key' => self::PROVIDER],
            ['type' => self::PROVIDER, 'name' => 'Fake provider', 'enabled' => $enabled],
        );
    }

    private function store(string $service = 'http', ?string $options = null): Store
    {
        return Store::factory()->create([
            'settings' => [
                'scraper_service' => $service,
                'scraper_service_settings' => $options,
                'locale_settings' => ['locale' => 'en_US', 'currency' => 'EUR'],
            ],
        ]);
    }

    private function fakeProvider(): FakeScraperProvider
    {
        $provider = resolve(ScraperProviderRegistry::class)->type(self::PROVIDER);
        $this->assertInstanceOf(FakeScraperProvider::class, $provider);

        return $provider;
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
        $radio = $livewire->instance()->form->getComponentByStatePath('data.settings.scraper_service', withAbsoluteStatePath: true);
        $this->assertInstanceOf(Radio::class, $radio);

        return $radio;
    }

    private function mountedScraperSelect(Testable $livewire): Select
    {
        $page = $livewire->instance();
        $form = $page->getSchema($page->getMountedActionSchemaName());
        $this->assertNotNull($form);
        $select = collect($form->getFlatComponents(withHidden: true))
            ->first(fn ($component): bool => $component instanceof Select && $component->getName() === 'test_scraper');
        $this->assertInstanceOf(Select::class, $select);

        return $select;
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

        // Filament rejects a disabled option, and the model keeps the provider too.
        $livewire
            ->fillForm(['settings.scraper_service' => self::PROVIDER])
            ->call('save')
            ->assertHasFormErrors(['settings.scraper_service']);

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
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('Renamed', $store->name);
        $this->assertSame(self::PROVIDER, $store->scraper_service);

        $this->withApiToken(User::factory()->create());
        $this->putJson("/api/stores/{$store->id}", ['name' => 'Via API', 'settings' => ['scraper_service' => self::PROVIDER]])
            ->assertOk();

        $this->assertSame('Via API', $store->fresh()->name);
        $this->assertSame(self::PROVIDER, $store->fresh()->scraper_service);
    }

    public function test_non_admin_cannot_change_provider_options_of_a_billed_store_in_the_form(): void
    {
        $this->fakeProvider()->optionKeys = ['country'];
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsUser();

        $this->editStore($store)
            ->assertFormFieldIsDisabled('settings.scraper_service_settings')
            ->fillForm(['name' => 'Renamed', 'settings.scraper_service_settings' => 'country=de'])
            ->call('save')
            ->assertHasNoFormErrors();

        $store->refresh();
        $this->assertSame('Renamed', $store->name);
        $this->assertSame('country=us', $store->settings['scraper_service_settings']);
    }

    public function test_non_admin_api_update_cannot_change_provider_options_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->withApiToken(User::factory()->create());

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => 'premium_proxy=true']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service_settings' => 'Only an admin can change the options of a paid scraper provider.']);

        $this->assertSame('country=us', $store->fresh()->settings['scraper_service_settings']);

        $this->putJson("/api/stores/{$store->id}", ['name' => 'Same options', 'settings' => ['scraper_service_settings' => 'country=us']])
            ->assertOk();
    }

    public function test_non_admin_model_save_keeps_provider_options_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsUser();

        $store->update(['settings' => array_merge($store->settings, ['scraper_service_settings' => 'premium_proxy=true'])]);

        $this->assertSame('country=us', $store->fresh()->settings['scraper_service_settings']);
    }

    public function test_non_admin_can_change_provider_options_of_a_free_provider_store(): void
    {
        $provider = $this->fakeProvider();
        $provider->billed = false;
        $provider->optionKeys = ['country'];
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsUser();

        $this->editStore($store)
            ->assertFormFieldIsEnabled('settings.scraper_service_settings')
            ->fillForm(['settings.scraper_service_settings' => 'country=de'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('country=de', $store->fresh()->settings['scraper_service_settings']);

        $this->withApiToken(User::factory()->create());
        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => 'country=fr']])
            ->assertOk();

        $this->assertSame('country=fr', $store->fresh()->settings['scraper_service_settings']);
    }

    public function test_admin_can_change_provider_options_of_a_billed_store(): void
    {
        $this->fakeProvider()->optionKeys = ['country'];
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsAdmin();

        $this->editStore($store)
            ->assertFormFieldIsEnabled('settings.scraper_service_settings')
            ->fillForm(['settings.scraper_service_settings' => 'country=de'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('country=de', $store->fresh()->settings['scraper_service_settings']);

        $this->withApiToken(User::factory()->admin()->create());
        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => 'country=fr']])
            ->assertOk();

        $this->assertSame('country=fr', $store->fresh()->settings['scraper_service_settings']);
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

    public function test_the_stores_table_shows_the_instance_name(): void
    {
        $this->actingAsAdmin();
        ScraperProviderInstance::factory()->type('scrapingbee')->create(['key' => 'scrapingbee_2', 'name' => 'Bee AU']);
        $store = Store::factory()->create(['settings' => ['scraper_service' => 'scrapingbee_2']]);

        Livewire::test(ListStores::class)
            ->assertTableColumnFormattedStateSet('settings.scraper_service', 'Bee AU', $store);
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

    public function test_import_of_an_unregistered_key_falls_back_to_http(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => 'nope'])])
            ->assertHasNoActionErrors();

        $this->assertSame('http', Store::query()->where('name', 'Imported')->firstOrFail()->scraper_service);
    }

    public function test_import_by_a_non_admin_cannot_set_a_billed_provider(): void
    {
        $this->actingAsUser();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => self::PROVIDER])])
            ->assertHasNoActionErrors();

        $this->assertSame('http', Store::query()->where('name', 'Imported')->firstOrFail()->scraper_service);
    }

    public function test_import_by_a_non_admin_warns_that_the_billed_provider_was_dropped(): void
    {
        $this->actingAsUser();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => self::PROVIDER])])
            ->assertHasNoActionErrors()
            ->assertNotified(__('Only an admin can put a store on the paid scraper provider :provider. The store was imported with the default scraper service. Ask an admin to change it.', ['provider' => 'Fake provider']));
    }

    public function test_import_by_an_admin_does_not_warn_about_a_dropped_provider(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $this->importJson(['scraper_service' => self::PROVIDER])])
            ->assertHasNoActionErrors()
            ->assertNotNotified(__('Only an admin can put a store on the paid scraper provider :provider. The store was imported with the default scraper service. Ask an admin to change it.', ['provider' => 'Fake provider']));

        $this->assertSame(self::PROVIDER, Store::query()->where('name', 'Imported')->firstOrFail()->scraper_service);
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

    public function test_product_source_form_offers_only_http_and_api(): void
    {
        $this->actingAsAdmin();

        $radio = Livewire::test(CreateProductSource::class)->instance()->form->getComponentByStatePath('data.settings.scraper_service', withAbsoluteStatePath: true);
        $this->assertInstanceOf(Radio::class, $radio);

        $this->assertSame(['http', 'api'], array_keys($radio->getOptions()));
    }

    public function test_product_source_api_rejects_a_provider_key(): void
    {
        $this->withApiToken(User::factory()->admin()->create());

        $this->postJson('/api/product-sources', [
            'name' => 'Source',
            'settings' => ['scraper_service' => self::PROVIDER],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service']);
    }

    public function test_non_admin_test_scrape_with_a_billed_provider_is_refused(): void
    {
        $store = $this->store();
        $this->actingAsUser();

        $livewire = $this->editStore($store)->mountAction('test');
        $this->assertTrue($this->mountedScraperSelect($livewire)->isOptionDisabled(self::PROVIDER, 'Fake provider'));

        $livewire
            ->call('runScrape', 'https://example.com/p', self::PROVIDER)
            ->assertNotified('Only an admin can use a paid scraper provider.');

        $this->assertSame(0, CountingWebScraper::$gets);
        $this->assertNull($livewire->get('testScrapeResult'));
    }

    public function test_test_scrape_with_an_unregistered_key_is_refused(): void
    {
        $store = $this->store();
        $this->actingAsAdmin();

        $this->editStore($store)
            ->call('runScrape', 'https://example.com/p', 'nope')
            ->assertNotified('This scraper service is not available.')
            ->assertSet('testScrapeResult', null);
    }

    public function test_non_admin_can_test_scrape_with_the_store_s_own_billed_provider(): void
    {
        $store = $this->store(self::PROVIDER);
        $this->actingAsUser();

        $livewire = $this->editStore($store)->mountAction('test');
        $this->assertFalse($this->mountedScraperSelect($livewire)->isOptionDisabled(self::PROVIDER, 'Fake provider'));

        $livewire->call('runScrape', 'https://example.com/p', self::PROVIDER);

        $this->assertGreaterThan(0, CountingWebScraper::$gets);
        $this->assertNotNull($livewire->get('testScrapeResult'));
    }

    public function test_admin_can_test_scrape_with_a_billed_provider(): void
    {
        $store = $this->store();
        $this->actingAsAdmin();

        $livewire = $this->editStore($store)->call('runScrape', 'https://example.com/p', self::PROVIDER);

        $this->assertGreaterThan(0, CountingWebScraper::$gets);
        $this->assertNotNull($livewire->get('testScrapeResult'));
    }

    public function test_non_admin_meta_extraction_with_a_billed_provider_is_rejected(): void
    {
        $this->withApiToken(User::factory()->create());

        $this->postJson('/api/meta-extraction', [
            'url' => 'https://example.com/product/1',
            'store' => ['settings' => ['scraper_service' => self::PROVIDER]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['store.settings.scraper_service' => 'Only an admin can use a paid scraper provider.']);

        $this->assertSame(0, CountingWebScraper::$gets);
    }

    public function test_non_admin_test_scrape_with_a_billed_provider_uses_the_saved_options(): void
    {
        $this->fakeProvider()->optionKeys = ['country', 'premium_proxy'];
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsUser();

        $this->editStore($store)
            ->set('data.settings.scraper_service_settings', 'premium_proxy=true')
            ->call('runScrape', 'https://example.com/p', self::PROVIDER);

        $this->assertSame(['country' => 'us'], CountingWebScraper::$lastOptions);
    }

    public function test_admin_test_scrape_with_a_billed_provider_uses_the_form_options(): void
    {
        $this->fakeProvider()->optionKeys = ['country', 'premium_proxy'];
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->actingAsAdmin();

        $this->editStore($store)
            ->set('data.settings.scraper_service_settings', 'premium_proxy=true')
            ->call('runScrape', 'https://example.com/p', self::PROVIDER);

        $this->assertSame(['premium_proxy' => 'true'], CountingWebScraper::$lastOptions);
    }

    public function test_non_admin_meta_extraction_keeps_the_saved_options_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER, 'country=us');
        $store->update(['domains' => [['domain' => 'example.com']]]);
        $this->withApiToken(User::factory()->create());

        $this->postJson('/api/meta-extraction', [
            'url' => 'https://example.com/product/1',
            'store' => ['settings' => ['scraper_service_settings' => 'premium_proxy=true']],
        ]);

        $this->assertGreaterThan(0, CountingWebScraper::$gets);
        $this->assertSame(['country' => 'us'], CountingWebScraper::$lastOptions);
    }

    public function test_non_admin_api_update_cannot_clear_provider_options_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->withApiToken(User::factory()->create());

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => null]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service_settings' => 'Only an admin can change the options of a paid scraper provider.']);

        $this->assertSame('country=us', $store->fresh()->settings['scraper_service_settings']);
    }

    public function test_admin_api_update_can_clear_provider_options_of_a_billed_store(): void
    {
        $store = $this->store(self::PROVIDER, 'country=us');
        $this->withApiToken(User::factory()->admin()->create());

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => null]])
            ->assertOk();

        $this->assertNull($store->fresh()->settings['scraper_service_settings'] ?? null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function storeServices(): array
    {
        return [
            'billed provider' => [self::PROVIDER],
            'http' => ['http'],
        ];
    }

    #[DataProvider('storeServices')]
    public function test_non_admin_api_update_with_array_provider_options_is_a_validation_error(string $service): void
    {
        $store = $this->store($service, 'country=us');
        $this->withApiToken(User::factory()->create());

        $this->putJson("/api/stores/{$store->id}", ['settings' => ['scraper_service_settings' => ['country' => 'us']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.scraper_service_settings']);

        $this->assertSame('country=us', $store->fresh()->settings['scraper_service_settings']);
    }

    public function test_heal_preview_is_refused_for_a_no_html_provider_when_healing_is_also_turned_off(): void
    {
        $this->fakeProvider()->html = false;
        $store = $this->store(self::PROVIDER);
        $store->update(['settings' => array_merge($store->settings, ['ai_self_healing_disabled' => true])]);
        $this->actingAsAdmin();

        $this->editStore($store)
            ->set('testUrl', 'https://example.com/p')
            ->set('testScrapeResult', ['body' => '<html></html>'])
            ->call('previewSelfHeal')
            ->assertNotified('AI healing does not apply to this scraper provider, because it reads no page selectors.');
    }

    public function test_two_stores_on_two_instances_of_one_type_use_their_own_instance(): void
    {
        resolve(ScraperProviderRegistry::class)->register(CustomFetchApiProvider::class);
        ScraperProviderInstance::factory()->type('custom_fetch_api')->enabled()->create(['key' => 'a', 'settings' => ['endpoint' => 'https://a.example/fetch', 'auth_type' => 'none']]);
        ScraperProviderInstance::factory()->type('custom_fetch_api')->enabled()->create(['key' => 'b', 'settings' => ['endpoint' => 'https://b.example/fetch', 'auth_type' => 'none']]);
        Http::fake(['*' => Http::response('<html><head><title>Widget</title></head><body><span class="price">$9.99</span></body></html>')]);

        $storeA = $this->store('a');
        $storeA->update(['domains' => [['domain' => 'shop-a.example']]]);
        $storeB = $this->store('b');
        $storeB->update(['domains' => [['domain' => 'shop-b.example']]]);

        ScrapeUrl::new('https://shop-a.example/p')->setSendUiNotifications(false)->scrape(['store' => $storeA, 'use_cache' => false]);
        ScrapeUrl::new('https://shop-b.example/p')->setSendUiNotifications(false)->scrape(['store' => $storeB, 'use_cache' => false]);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://a.example/fetch')
            && str_contains(urldecode($request->url()), 'https://shop-a.example/p'));
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://b.example/fetch')
            && str_contains(urldecode($request->url()), 'https://shop-b.example/p'));
    }
}
