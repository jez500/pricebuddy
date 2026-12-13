<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreProxyFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['email' => 'test@test.com']));
    }

    protected function editStore(Store $store): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->set('data.domains', null)
            ->fillForm([
                'domains' => [['domain' => 'example.com']],
                'settings.locale_settings.locale' => 'en_US',
                'settings.locale_settings.currency' => 'USD',
            ]);
    }

    public function test_the_proxy_field_persists(): void
    {
        $store = Store::factory()->create(['settings' => ['scraper_service' => 'http']]);

        $this->editStore($store)
            ->fillForm(['settings.proxy' => 'http://proxy.example.com:3128'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('http://proxy.example.com:3128', $store->fresh()->proxy);
    }

    public function test_an_invalid_proxy_is_rejected(): void
    {
        $store = Store::factory()->create(['settings' => ['scraper_service' => 'http']]);

        $this->editStore($store)
            ->fillForm(['settings.proxy' => 'ftp://proxy.example.com:21'])
            ->call('save')
            ->assertHasFormErrors(['settings.proxy']);

        $this->assertNull($store->fresh()->proxy);
    }
}
