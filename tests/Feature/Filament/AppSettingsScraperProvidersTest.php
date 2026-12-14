<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Livewire\ScraperProviderList;
use App\Models\ScraperProviderInstance;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\Presets\ScrapingBeeProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\FakeNestedSecretScraperProvider;
use Tests\Fakes\FakeSecretScraperProvider;
use Tests\TestCase;

class AppSettingsScraperProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::setSetting('integrated_services', []);
        $this->flushSettings();

        $registry = new ScraperProviderRegistry;
        $registry->register(FakeSecretScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);

        $this->actingAs(User::factory()->admin()->create());
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        Once::flush();

        parent::tearDown();
    }

    private function flushSettings(): void
    {
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
    }

    private function storedKey(): ?string
    {
        $this->flushSettings();

        return data_get(SettingsHelper::getSetting('integrated_services', []), 'scraper_providers.fake_provider.api_key');
    }

    /**
     * Add an instance of the fake provider through the create form.
     */
    private function addFakeProvider(string $key): ScraperProviderInstance
    {
        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Fake one', 'settings' => ['api_key' => $key], 'enabled' => true], arguments: ['type' => 'fake_provider'])
            ->assertHasNoActionErrors();

        return ScraperProviderInstance::query()->where('name', 'Fake one')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function fakeInstance(array $settings): ScraperProviderInstance
    {
        return ScraperProviderInstance::factory()->type('fake_provider')->enabled()->create(['name' => 'Fake one', 'settings' => $settings]);
    }

    public function test_the_scraping_tab_shows_each_registered_provider(): void
    {
        Livewire::test(AppSettingsPage::class)
            ->assertSeeLivewire(ScraperProviderList::class);

        Livewire::test(ScraperProviderList::class)
            ->assertSee('Scraper providers')
            ->mountAction('addProvider')
            ->assertSee('Fake provider');
    }

    public function test_saving_encrypts_a_secret_field(): void
    {
        $stored = $this->addFakeProvider('secret-1')->settings['api_key'];

        $this->assertNotSame('secret-1', $stored);
        $this->assertSame('secret-1', Crypt::decryptString($stored));
    }

    public function test_a_blank_secret_keeps_the_stored_value(): void
    {
        $instance = $this->addFakeProvider('secret-1');

        Livewire::test(ScraperProviderList::class)
            ->callAction('edit', data: ['settings' => ['api_key' => '']], arguments: ['id' => $instance->id])
            ->assertHasNoActionErrors();

        $this->assertSame('secret-1', Crypt::decryptString($instance->refresh()->settings['api_key']));
    }

    public function test_the_form_does_not_send_the_stored_secret_back(): void
    {
        $instance = $this->addFakeProvider('secret-1');

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertActionDataSet(['settings.api_key' => null, 'enabled' => true])
            ->assertDontSee($instance->settings['api_key'], false);
    }

    public function test_the_page_saves_again_with_a_blank_stored_key_for_a_real_preset(): void
    {
        $this->useScrapingBee();

        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Bee', 'settings' => ['api_key' => 'bee-key'], 'enabled' => true], arguments: ['type' => 'scrapingbee'])
            ->assertHasNoActionErrors();

        $instance = ScraperProviderInstance::query()->where('name', 'Bee')->firstOrFail();

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertActionDataSet(['settings.api_key' => null])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('bee-key', Crypt::decryptString($instance->refresh()->settings['api_key']));
    }

    public function test_enabling_a_real_preset_with_no_key_and_nothing_stored_fails_validation(): void
    {
        $this->useScrapingBee();

        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Bee', 'settings' => ['api_key' => ''], 'enabled' => true], arguments: ['type' => 'scrapingbee'])
            ->assertHasActionErrors(['settings.api_key' => 'required']);

        $this->assertSame(0, ScraperProviderInstance::query()->count());
    }

    private function useScrapingBee(): void
    {
        $registry = new ScraperProviderRegistry;
        $registry->register(ScrapingBeeProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
    }

    private function useNestedProvider(): void
    {
        $registry = new ScraperProviderRegistry;
        $registry->register(FakeNestedSecretScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
    }

    public function test_a_nested_secret_with_closure_conditions_renders_and_gets_the_keep_hint(): void
    {
        $this->useNestedProvider();
        $instance = $this->fakeInstance(['mode' => 'live', 'api_key' => Crypt::encryptString('nested-secret')]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertSuccessful()
            ->assertSee('Key for mode live. Leave blank to keep the current key.');
    }

    public function test_a_nested_required_secret_is_required_only_while_nothing_is_stored(): void
    {
        $this->useNestedProvider();

        $create = fn (string $name, string $mode) => Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => $name, 'settings' => ['mode' => $mode, 'api_key' => '']], arguments: ['type' => 'fake_provider']);

        $create('Live', 'live')->assertHasActionErrors(['settings.api_key' => 'required']);
        $create('None', 'none')->assertHasNoActionErrors();

        $instance = $this->fakeInstance(['mode' => 'live', 'api_key' => Crypt::encryptString('nested-secret')]);

        Livewire::test(ScraperProviderList::class)
            ->callAction('edit', data: ['settings' => ['mode' => 'live', 'api_key' => '']], arguments: ['id' => $instance->id])
            ->assertHasNoActionErrors();

        $this->assertSame('nested-secret', Crypt::decryptString($instance->refresh()->settings['api_key']));
    }

    /**
     * @return array<string, array{0: string|null, 1: string, 2: string|null}>
     */
    public static function storedStates(): array
    {
        return [
            'nothing stored' => [null, 'No key stored', null],
            'a key stored' => ['encrypt', 'Key stored', 'Leave blank to keep the current key.'],
            'a key the app key cannot decrypt' => ['not-encrypted', 'Stored key cannot be decrypted', 'Enter the key again.'],
        ];
    }

    #[DataProvider('storedStates')]
    public function test_a_secret_field_shows_whether_a_key_is_stored(?string $stored, string $hint, ?string $helperText): void
    {
        $value = $stored === 'encrypt' ? Crypt::encryptString('secret-1') : $stored;
        $instance = $this->fakeInstance(['api_key' => $value]);

        $form = Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertSee($hint);

        if ($helperText !== null) {
            $form->assertSee($helperText);
        } else {
            $form->assertDontSee('Leave blank to keep the current key.');
        }

        foreach (array_diff(['No key stored', 'Key stored', 'Stored key cannot be decrypted'], [$hint]) as $other) {
            // "Key stored" is part of "No key stored", so compare whole hints only.
            if (! str_contains($hint, $other)) {
                $form->assertDontSee($other);
            }
        }
    }

    public function test_the_page_does_not_send_the_old_provider_settings_and_keeps_them_on_save(): void
    {
        $ciphertext = Crypt::encryptString('old-secret');
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => ['fake_provider' => ['enabled' => true, 'api_key' => $ciphertext]]]);
        $this->flushSettings();

        $page = Livewire::test(AppSettingsPage::class)
            ->assertSet('data.integrated_services.scraper_providers', null)
            ->assertDontSee($ciphertext, false);

        $page->call('save')->assertHasNoFormErrors();

        $this->assertSame($ciphertext, $this->storedKey());
    }
}
