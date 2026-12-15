<?php

namespace Tests\Feature\Livewire;

use App\Filament\Pages\AppSettingsPage;
use App\Livewire\ScraperProviderList;
use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Models\User;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Tests\TestCase;

class ScraperProviderFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_add_creates_an_instance_with_an_encrypted_key(): void
    {
        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Bee AU', 'settings' => ['api_key' => 'plain-key'], 'enabled' => true], arguments: ['type' => 'scrapingbee'])
            ->assertHasNoActionErrors();

        $row = ScraperProviderInstance::query()->where('name', 'Bee AU')->firstOrFail();
        $this->assertSame('scrapingbee', $row->key);
        $this->assertSame('scrapingbee', $row->type);
        $this->assertTrue($row->enabled);
        $this->assertNotSame('plain-key', $row->settings['api_key']);
        $this->assertSame('plain-key', Crypt::decryptString($row->settings['api_key']));
    }

    public function test_a_second_instance_of_a_type_gets_the_next_key(): void
    {
        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee', 'type' => 'scrapingbee', 'name' => 'ScrapingBee']);

        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Bee US', 'settings' => ['api_key' => 'k']], arguments: ['type' => 'scrapingbee'])
            ->assertHasNoActionErrors();

        $this->assertSame('scrapingbee_2', ScraperProviderInstance::query()->where('name', 'Bee US')->value('key'));
    }

    public function test_the_name_defaults_to_the_type_label_only_for_the_first_instance(): void
    {
        $component = Livewire::test(ScraperProviderList::class)
            ->mountAction('create', ['type' => 'scrapingbee'])
            ->assertActionDataSet(['name' => 'ScrapingBee', 'enabled' => true]);

        ScraperProviderInstance::factory()->create(['key' => 'scrapingbee', 'type' => 'scrapingbee', 'name' => 'Bee']);

        $component->unmountAction()
            ->mountAction('create', ['type' => 'scrapingbee'])
            ->assertActionDataSet(['name' => null]);
    }

    public function test_a_duplicate_name_is_rejected(): void
    {
        ScraperProviderInstance::factory()->create(['name' => 'Bee AU']);

        Livewire::test(ScraperProviderList::class)
            ->callAction('create', data: ['name' => 'Bee AU', 'settings' => ['api_key' => 'k']], arguments: ['type' => 'scrapingbee'])
            ->assertHasActionErrors(['name' => 'unique']);

        $this->assertSame(1, ScraperProviderInstance::query()->count());
    }

    public function test_an_edit_may_keep_its_own_name(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['name' => 'Home proxy', 'settings' => ['host' => 'p.example', 'port' => '8080']]);

        Livewire::test(ScraperProviderList::class)
            ->callAction('edit', data: ['name' => 'Home proxy', 'settings' => ['port' => '3128']], arguments: ['id' => $instance->id])
            ->assertHasNoActionErrors();

        // Filament 4 saves an integer() field as an integer.
        $this->assertSame(3128, $instance->refresh()->settings['port']);
    }

    public function test_rename_keeps_the_key_and_the_stores(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create([
            'key' => 'home',
            'name' => 'Home proxy',
            'settings' => ['host' => 'p.example', 'port' => '8080'],
        ]);
        $store = Store::factory()->create(['settings' => ['scraper_service' => 'home']]);

        Livewire::test(ScraperProviderList::class)
            ->callAction('edit', data: ['name' => 'Office proxy'], arguments: ['id' => $instance->id])
            ->assertHasNoActionErrors();

        $instance->refresh();
        $this->assertSame('home', $instance->key);
        $this->assertSame('custom_proxy', $instance->type);
        $this->assertSame('Office proxy', $instance->name);
        $this->assertSame('home', $store->refresh()->settings['scraper_service']);
        $this->assertSame('Office proxy', resolve(ScraperProviderRegistry::class)->get('home')?->label());
    }

    public function test_edit_with_a_blank_secret_keeps_the_stored_one(): void
    {
        $cipher = Crypt::encryptString('old');
        $instance = ScraperProviderInstance::factory()->create([
            'key' => 'scrapingbee',
            'type' => 'scrapingbee',
            'name' => 'Bee',
            'enabled' => true,
            'settings' => ['api_key' => $cipher],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertActionDataSet(['name' => 'Bee', 'enabled' => true, 'settings.api_key' => null])
            ->assertMountedActionModalSee('Key stored')
            ->assertMountedActionModalDontSee($cipher, false)
            ->setActionData(['settings.api_key' => ''])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('old', Crypt::decryptString($instance->refresh()->settings['api_key']));
    }

    public function test_edit_with_a_new_secret_replaces_the_stored_one(): void
    {
        $instance = ScraperProviderInstance::factory()->create([
            'key' => 'scrapingbee',
            'type' => 'scrapingbee',
            'settings' => ['api_key' => Crypt::encryptString('old')],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->callAction('edit', data: ['settings' => ['api_key' => 'new']], arguments: ['id' => $instance->id])
            ->assertHasNoActionErrors();

        $this->assertSame('new', Crypt::decryptString($instance->refresh()->settings['api_key']));
    }

    public function test_the_catalogue_lists_every_type_with_its_add_count(): void
    {
        ScraperProviderInstance::factory()->type('custom_proxy')->create();

        $component = Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->assertMountedActionModalSee('Add a scraper provider')
            ->assertMountedActionModalSee('Search providers')
            ->assertMountedActionModalSee('1 added')
            ->assertMountedActionModalSee('Free or self-hosted');

        foreach (resolve(ScraperProviderRegistry::class)->types() as $type) {
            $component->assertMountedActionModalSee($type->typeLabel());
            $component->assertMountedActionModalSee("replaceMountedAction('create', { type: '{$type->typeKey()}' })", false);
        }
    }

    public function test_affiliate_links_carry_a_title_only_when_affiliates_are_enabled(): void
    {
        $title = 'title="Support PriceBuddy with this affiliate link"';

        config([
            'affiliates.enabled' => true,
            'affiliates.providers' => ['scrapingbee' => ['query_params' => ['ref' => 'test-ref']]],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->call('replaceMountedAction', 'create', ['type' => 'scrapingbee'])
            ->assertMountedActionModalSee('href="https://www.scrapingbee.com/pricing/?ref=test-ref" target="_blank" rel="noopener" '.$title, false);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->call('replaceMountedAction', 'create', ['type' => 'scrapfly'])
            ->assertMountedActionModalDontSee($title, false);

        config(['affiliates.enabled' => false]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->call('replaceMountedAction', 'create', ['type' => 'scrapingbee'])
            ->assertMountedActionModalDontSee($title, false);
    }

    public function test_the_create_form_shows_the_cost_and_the_links_and_goes_back_to_the_catalogue(): void
    {
        config([
            'affiliates.enabled' => true,
            'affiliates.providers.scrapingbee' => ['query_params' => ['ref' => 'test-ref']],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('addProvider')
            ->call('replaceMountedAction', 'create', ['type' => 'scrapingbee'])
            ->assertActionMounted('create')
            ->assertMountedActionModalSee('ScrapingBee')
            ->assertMountedActionModalSee('Paid per request')
            ->assertMountedActionModalSee('href="https://www.scrapingbee.com/documentation/?ref=test-ref" target="_blank" rel="noopener"', false)
            ->assertMountedActionModalSee('Pricing')
            ->assertMountedActionModalSee('Sign up')
            ->assertMountedActionModalSee('All providers')
            ->assertMountedActionModalSee('Add provider')
            ->call('replaceMountedAction', 'addProvider')
            ->assertActionMounted('addProvider')
            ->assertMountedActionModalSee('Add a scraper provider');
    }

    public function test_the_edit_form_has_no_back_link_and_saves_changes(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create();

        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->assertMountedActionModalSee('Save changes')
            ->assertMountedActionModalDontSee('All providers');
    }

    public function test_an_admin_can_make_the_same_staged_create_and_edit_calls(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create([
            'name' => 'Home proxy',
            'settings' => ['host' => 'p.example', 'port' => '8080'],
        ]);

        Livewire::test(ScraperProviderList::class)
            ->mountAction('create', ['type' => 'scrapingbee'])
            ->setActionData(['name' => 'Sneaky', 'settings' => ['api_key' => 'k']])
            ->call('callMountedAction')
            ->assertHasNoActionErrors();
        Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->setActionData(['name' => 'Renamed'])
            ->call('callMountedAction')
            ->assertHasNoActionErrors();

        $this->assertSame(2, ScraperProviderInstance::query()->count());
        $this->assertSame('Renamed', $instance->refresh()->name);
    }

    public function test_a_non_admin_cannot_create_or_edit(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create([
            'name' => 'Home proxy',
            'settings' => ['host' => 'p.example', 'port' => '8080'],
        ]);

        $create = Livewire::test(ScraperProviderList::class)
            ->mountAction('create', ['type' => 'scrapingbee'])
            ->setActionData(['name' => 'Sneaky', 'settings' => ['api_key' => 'k']]);
        $edit = Livewire::test(ScraperProviderList::class)
            ->mountAction('edit', ['id' => $instance->id])
            ->setActionData(['name' => 'Renamed']);

        $this->actingAs(User::factory()->create());

        $create->call('callMountedAction');
        $edit->call('callMountedAction');
        Livewire::test(ScraperProviderList::class)->assertForbidden();

        $this->assertSame(1, ScraperProviderInstance::query()->count());
        $this->assertSame('Home proxy', $instance->refresh()->name);
    }

    public function test_the_settings_page_shows_the_provider_list(): void
    {
        Livewire::test(AppSettingsPage::class)
            ->assertSeeLivewire(ScraperProviderList::class);
    }

    public function test_saving_the_settings_page_does_not_change_providers(): void
    {
        $instance = ScraperProviderInstance::factory()->type('custom_proxy')->create(['name' => 'Home proxy', 'settings' => ['host' => 'p.example', 'port' => '8080']]);
        $before = $instance->refresh()->getAttributes();

        Livewire::test(AppSettingsPage::class)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, ScraperProviderInstance::query()->count());
        $this->assertSame($before, $instance->refresh()->getAttributes());
    }
}
