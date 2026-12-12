<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Models\User;
use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Tests\TestCase;

class AppSettingsAliExpressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::setSetting('integrated_services', []);
        $this->flushSettings();

        $this->actingAs(User::factory()->admin()->create());
    }

    protected function flushSettings(): void
    {
        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();
    }

    public function test_the_keys_are_saved_and_the_secret_is_encrypted(): void
    {
        Livewire::test(AppSettingsPage::class)
            ->fillForm([
                'integrated_services.aliexpress.enabled' => true,
                'integrated_services.aliexpress.app_key' => '12345',
                'integrated_services.aliexpress.app_secret' => 'my-secret',
                'integrated_services.aliexpress.tracking_id' => 'my-tracking',
                'integrated_services.aliexpress.country' => 'IT',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->flushSettings();
        $settings = IntegrationHelper::getAliExpressSettings();

        $this->assertTrue(IntegrationHelper::isAliExpressEnabled());
        $this->assertSame('12345', $settings['app_key']);
        $this->assertSame('my-tracking', $settings['tracking_id']);
        $this->assertNotSame('my-secret', $settings['app_secret']);
        $this->assertSame('my-secret', Crypt::decryptString($settings['app_secret']));
    }

    public function test_a_blank_secret_keeps_the_stored_one(): void
    {
        SettingsHelper::setSetting('integrated_services', ['aliexpress' => [
            'enabled' => true, 'app_key' => '12345', 'app_secret' => Crypt::encryptString('keep-me'), 'tracking_id' => 'my-tracking',
        ]]);
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->fillForm([
                'integrated_services.aliexpress.app_key' => '67890',
                'integrated_services.aliexpress.app_secret' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->flushSettings();
        $settings = IntegrationHelper::getAliExpressSettings();

        $this->assertSame('67890', $settings['app_key']);
        $this->assertSame('keep-me', Crypt::decryptString($settings['app_secret']));
    }

    public function test_turning_it_off_keeps_the_stored_keys(): void
    {
        SettingsHelper::setSetting('integrated_services', ['aliexpress' => [
            'enabled' => true, 'app_key' => '12345', 'app_secret' => Crypt::encryptString('keep-me'),
            'tracking_id' => 'my-tracking', 'country' => 'IT', 'language' => 'IT',
        ]]);
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->fillForm(['integrated_services.aliexpress.enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->flushSettings();
        $settings = IntegrationHelper::getAliExpressSettings();

        $this->assertFalse($settings['enabled']);
        $this->assertSame('12345', $settings['app_key']);
        $this->assertSame('my-tracking', $settings['tracking_id']);
        $this->assertSame('IT', $settings['country']);
        $this->assertSame('keep-me', Crypt::decryptString($settings['app_secret']));
    }

    public function test_the_stored_secret_is_not_put_in_the_field(): void
    {
        SettingsHelper::setSetting('integrated_services', ['aliexpress' => [
            'enabled' => true, 'app_key' => '12345', 'app_secret' => Crypt::encryptString('keep-me'), 'tracking_id' => 'my-tracking',
        ]]);
        $this->flushSettings();

        Livewire::test(AppSettingsPage::class)
            ->assertFormSet(['integrated_services.aliexpress.app_key' => '12345'])
            ->assertFormSet(['integrated_services.aliexpress.app_secret' => null]);
    }

    public function test_the_keys_are_required_when_it_is_on(): void
    {
        Livewire::test(AppSettingsPage::class)
            ->fillForm(['integrated_services.aliexpress.enabled' => true])
            ->call('save')
            ->assertHasFormErrors([
                'integrated_services.aliexpress.app_key',
                'integrated_services.aliexpress.app_secret',
                'integrated_services.aliexpress.tracking_id',
            ]);
    }
}
