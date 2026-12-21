<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ScraperProviderList;
use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScraperProviderListTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_instances_with_their_store_count(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'home', 'name' => 'Home proxy', 'settings' => ['host' => 'p.example', 'port' => '8080']]);
        Store::factory()->create(['settings' => ['scraper_service' => 'home']]);

        Livewire::test(ScraperProviderList::class)
            ->assertSee('Home proxy')
            ->assertSee('p.example:8080')
            ->assertSee('Used by 1 store');
    }

    public function test_the_tile_and_the_name_open_the_edit_modal(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['name' => 'Home proxy']);
        $editCall = 'wire:click="mountAction(\'edit\', { id: '.$instance->id.' })"';

        Livewire::test(ScraperProviderList::class)
            ->assertSeeHtml('<button type="button" class="pb-providers__name" '.$editCall.'>Home proxy</button>')
            ->assertSeeHtmlInOrder(['class="pb-providers__tile"', $editCall, 'class="pb-providers__name"', $editCall]);
    }

    /**
     * The view teleports the modals to the body. Filament updates a partial only
     * inside the component, so the modal must come with a full render.
     */
    public function test_mounting_an_action_renders_the_whole_component(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(ScraperProviderList::class)
            ->call('mountAction', 'addProvider')
            ->assertSee(__('Add a scraper provider'));

        $this->assertNotEmpty($component->effects['html'] ?? null);
        $this->assertEmpty($component->effects['partials'] ?? []);
    }

    public function test_shows_the_empty_state(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ScraperProviderList::class)
            ->assertSee('No scraper providers yet. Add one to use it for a store.');
    }

    public function test_toggle_flips_enabled(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['enabled' => false]);

        Livewire::test(ScraperProviderList::class)->call('toggle', $instance->id);

        $this->assertTrue($instance->refresh()->enabled);
    }

    public function test_delete_is_blocked_while_a_store_uses_the_instance(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['key' => 'home']);
        Store::factory()->create(['settings' => ['scraper_service' => 'home']]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('delete', ['id' => $instance->id])
            ->assertSee('Used by 1 store. Move it to another provider first.')
            ->callMountedAction();

        $this->assertModelExists($instance);
    }

    public function test_delete_removes_an_unused_instance(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create();

        Livewire::test(ScraperProviderList::class)
            ->callAction('delete', arguments: ['id' => $instance->id]);

        $this->assertModelMissing($instance);
    }

    public function test_an_unknown_type_shows_a_warning_and_can_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('removed_type')->create();

        Livewire::test(ScraperProviderList::class)
            ->assertSee('Unknown provider type')
            ->callAction('delete', arguments: ['id' => $instance->id]);

        $this->assertModelMissing($instance);
    }

    public function test_a_non_admin_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ScraperProviderList::class)->assertForbidden();
    }

    public function test_a_non_admin_cannot_toggle_directly(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['enabled' => false]);
        $component = Livewire::test(ScraperProviderList::class);

        $this->actingAs(User::factory()->create());
        $component->call('toggle', $instance->id)->assertForbidden();

        $this->assertFalse($instance->refresh()->enabled);
    }

    public function test_a_disabled_instance_with_an_undecryptable_key_says_so(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ScraperProviderInstance::factory()->type('scrapingbee')->create([
            'enabled' => false,
            'settings' => ['api_key' => 'not-ciphertext'],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->assertSee('Key cannot be decrypted')
            ->assertDontSee('Not configured');
    }
}
