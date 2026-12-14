<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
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

    private const ENABLED = 'integrated_services.scraper_providers.fake_provider.enabled';

    private const API_KEY = 'integrated_services.scraper_providers.fake_provider.api_key';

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

    private function saveKey(string $key): void
    {
        Livewire::test(AppSettingsPage::class)
            ->fillForm([self::ENABLED => true, self::API_KEY => $key])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_the_scraping_tab_shows_each_registered_provider(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        Livewire::test(AppSettingsPage::class)
            ->assertSee('Scraper providers')
            ->assertSee('Fake provider');
    }

    public function test_saving_encrypts_a_secret_field(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->saveKey('secret-1');

        $stored = $this->storedKey();
        $this->assertNotSame('secret-1', $stored);
        $this->assertSame('secret-1', Crypt::decryptString($stored));
    }

    public function test_a_blank_secret_keeps_the_stored_value(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->saveKey('secret-1');
        $this->saveKey('');

        $this->assertSame('secret-1', Crypt::decryptString($this->storedKey()));
    }

    public function test_the_form_does_not_send_the_stored_secret_back(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->saveKey('secret-1');
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->assertSet('data.integrated_services.scraper_providers.fake_provider.api_key', null)
            ->assertSet('data.integrated_services.scraper_providers.fake_provider.enabled', true);
    }

    public function test_the_page_saves_again_with_a_blank_stored_key_for_a_real_preset(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->useScrapingBee();

        Livewire::test(AppSettingsPage::class)
            ->fillForm([
                'integrated_services.scraper_providers.scrapingbee.enabled' => true,
                'integrated_services.scraper_providers.scrapingbee.api_key' => 'bee-key',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->assertSet('data.integrated_services.scraper_providers.scrapingbee.api_key', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->flushSettings();
        $stored = data_get(SettingsHelper::getSetting('integrated_services', []), 'scraper_providers.scrapingbee.api_key');
        $this->assertSame('bee-key', Crypt::decryptString($stored));
    }

    public function test_enabling_a_real_preset_with_no_key_and_nothing_stored_fails_validation(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->useScrapingBee();

        Livewire::test(AppSettingsPage::class)
            ->fillForm([
                'integrated_services.scraper_providers.scrapingbee.enabled' => true,
                'integrated_services.scraper_providers.scrapingbee.api_key' => '',
            ])
            ->call('save')
            ->assertHasFormErrors(['integrated_services.scraper_providers.scrapingbee.api_key' => 'required']);
    }

    private function useScrapingBee(): void
    {
        $registry = new ScraperProviderRegistry;
        $registry->register(ScrapingBeeProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
    }

    public function test_with_no_providers_registered_the_section_is_hidden(): void
    {
        $this->app->instance(ScraperProviderRegistry::class, new ScraperProviderRegistry);

        Livewire::test(AppSettingsPage::class)
            ->assertDontSee('Scraper providers')
            ->assertDontSee('Fake provider');
    }

    private function useNestedProvider(): void
    {
        $registry = new ScraperProviderRegistry;
        $registry->register(FakeNestedSecretScraperProvider::class);
        $this->app->instance(ScraperProviderRegistry::class, $registry);
    }

    public function test_a_nested_secret_with_closure_conditions_renders_and_gets_the_keep_hint(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->useNestedProvider();
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => ['fake_provider' => [
            'enabled' => true, 'mode' => 'live', 'api_key' => Crypt::encryptString('nested-secret'),
        ]]]);
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->assertSuccessful()
            ->assertSee('Key for mode live. Leave blank to keep the current key.');
    }

    public function test_a_nested_required_secret_is_required_only_while_nothing_is_stored(): void
    {
        $this->markTestSkipped('Replaced in Task 8');

        $this->useNestedProvider();
        $mode = 'integrated_services.scraper_providers.fake_provider.mode';

        Livewire::test(AppSettingsPage::class)
            ->fillForm([self::ENABLED => true, $mode => 'live', self::API_KEY => ''])
            ->call('save')
            ->assertHasFormErrors([self::API_KEY => 'required']);

        Livewire::test(AppSettingsPage::class)
            ->fillForm([self::ENABLED => true, $mode => 'none', self::API_KEY => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->saveKey('nested-secret');
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->fillForm([self::ENABLED => true, $mode => 'live', self::API_KEY => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('nested-secret', Crypt::decryptString((string) $this->storedKey()));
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
        $this->markTestSkipped('Replaced in Task 8');

        $value = $stored === 'encrypt' ? Crypt::encryptString('secret-1') : $stored;
        SettingsHelper::setSetting('integrated_services', ['scraper_providers' => ['fake_provider' => ['enabled' => true, 'api_key' => $value]]]);
        $this->flushSettings();

        $page = Livewire::test(AppSettingsPage::class)->assertSee($hint);

        if ($helperText !== null) {
            $page->assertSee($helperText);
        } else {
            $page->assertDontSee('Leave blank to keep the current key.');
        }

        foreach (array_diff(['No key stored', 'Key stored', 'Stored key cannot be decrypted'], [$hint]) as $other) {
            // "Key stored" is part of "No key stored", so compare whole hints only.
            if (! str_contains($hint, $other)) {
                $page->assertDontSee($other);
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
