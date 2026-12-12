<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The fetch URL template points at a service of one PriceBuddy install. Stores are
 * shared by every user of the install, so only an admin sets it, and it is not part
 * of a store shared with another install.
 */
class StoreFetchUrlTemplateFormTest extends TestCase
{
    use RefreshDatabase;

    protected const string TEMPLATE = 'http://aliexpress-api:5005/get-product?url={url}';

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->actingAs(User::factory()->admin()->create());
        $this->store = Store::factory()->create(['settings' => [
            'scraper_service' => 'http',
            'locale_settings' => ['locale' => 'en_US', 'currency' => 'EUR'],
        ]]);
    }

    public function test_an_admin_can_set_the_template(): void
    {
        Livewire::test(EditStore::class, ['record' => $this->store->getKey()])
            ->set('data.domains', null)
            ->fillForm(['domains' => [['domain' => 'example.com']], 'settings.fetch_url_template' => self::TEMPLATE])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(self::TEMPLATE, $this->store->refresh()->fetch_url_template);
    }

    public function test_the_form_refuses_a_template_without_a_placeholder(): void
    {
        Livewire::test(EditStore::class, ['record' => $this->store->getKey()])
            ->set('data.domains', null)
            ->fillForm(['domains' => [['domain' => 'example.com']], 'settings.fetch_url_template' => 'http://aliexpress-api:5005/get-product'])
            ->call('save')
            ->assertHasFormErrors(['settings.fetch_url_template']);
    }

    public function test_a_non_admin_cannot_change_the_template(): void
    {
        $this->store->update(['settings' => array_merge($this->store->settings, ['fetch_url_template' => self::TEMPLATE])]);
        $this->actingAs(User::factory()->create());

        Livewire::test(EditStore::class, ['record' => $this->store->getKey()])
            ->assertFormFieldIsDisabled('settings.fetch_url_template')
            ->fillForm(['name' => 'Renamed', 'domains' => [['domain' => 'example.com']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->store->refresh();
        $this->assertSame('Renamed', $this->store->name);
        $this->assertSame(self::TEMPLATE, $this->store->fetch_url_template, 'a non-admin save keeps the saved template');

        $this->store->update(['settings' => array_merge($this->store->settings, ['fetch_url_template' => 'https://attacker.example/{url}'])]);
        $this->assertSame(self::TEMPLATE, $this->store->refresh()->fetch_url_template, 'the model keeps it too, eg for the API');
    }

    public function test_a_non_admin_cannot_create_a_store_with_a_template(): void
    {
        $this->actingAs(User::factory()->create());

        $store = Store::factory()->create(['settings' => ['scraper_service' => 'http', 'fetch_url_template' => self::TEMPLATE]]);

        $this->assertNull($store->refresh()->fetch_url_template);
    }

    public function test_sharing_leaves_out_the_template(): void
    {
        $this->store->update(['settings' => array_merge($this->store->settings, ['fetch_url_template' => self::TEMPLATE])]);

        Livewire::test(EditStore::class, ['record' => $this->store->getKey()])
            ->mountAction('share_store')
            ->assertSee('"scraper_service"')
            ->assertDontSee('"fetch_url_template"');
    }

    public function test_import_ignores_the_template(): void
    {
        $json = json_encode([
            'name' => 'Imported',
            'domains' => [['domain' => 'imported.example']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'h1'],
                'price' => ['type' => 'selector', 'value' => '.price'],
            ],
            'settings' => ['scraper_service' => 'http', 'fetch_url_template' => 'http://someone-elses-service:5005/{url}'],
        ]);

        Livewire::test(ListStores::class)
            ->callAction('import_store', data: ['json' => $json])
            ->assertHasNoActionErrors();

        $this->assertNull(Store::query()->where('name', 'Imported')->firstOrFail()->fetch_url_template);
    }
}
