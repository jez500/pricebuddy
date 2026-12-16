<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreAvailabilitySchemaOrgTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['email' => 'test@test.com']));
    }

    public function test_match_values_hidden_for_schema_org_and_shown_for_selector(): void
    {
        $store = Store::factory()->create([
            'scrape_strategy' => ['availability' => ['type' => 'selector', 'value' => '.stock']],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertSee('Stock status text')
            ->assertSee('Default status')
            ->set('data.scrape_strategy.availability.type', 'schema_org')
            ->assertDontSee('Stock status text')
            ->assertDontSee('Default status');
    }

    public function test_the_store_form_groups_its_fields_in_tabs(): void
    {
        $store = Store::factory()->create();

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertSeeText('Store')
            ->assertSeeText('Product data')
            ->assertSeeText('Stock & variants')
            ->assertSeeText('Price adjustments')
            ->assertSeeText('Advanced');
    }

    public function test_saved_stock_text_is_kept_while_the_availability_value_is_empty(): void
    {
        $store = Store::factory()->create([
            'settings' => ['locale_settings' => ['locale' => 'en', 'currency' => 'AUD']],
            'scrape_strategy' => array_merge(Store::factory()->make()->scrape_strategy->toArray(), [
                'availability' => [
                    'type' => 'selector',
                    'value' => '',
                    'match' => ['out_of_stock' => ['type' => 'match', 'value' => 'Sold out'], 'default' => 'in_stock'],
                ],
            ]),
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertDontSee('Stock status text')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Sold out', data_get($store->fresh()->scrape_strategy->toArray(), 'availability.match.out_of_stock.value'));
    }

    public function test_stock_text_shows_when_variants_read_their_availability(): void
    {
        $store = Store::factory()->create([
            'scrape_strategy' => ['availability' => ['type' => 'selector', 'value' => '']],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertDontSee('Stock status text')
            ->set('data.scrape_strategy.variants.type', 'json')
            ->set('data.scrape_strategy.variants.availability', 'inventory.status')
            ->assertSee('Stock status text')
            ->assertSee('Default status');
    }

    public function test_the_variant_availability_path_updates_the_form_on_blur(): void
    {
        $store = Store::factory()->create([
            'scrape_strategy' => ['variants' => ['type' => 'json']],
        ]);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->assertSeeHtml('wire:model.live.blur="data.scrape_strategy.variants.availability"');
    }
}
