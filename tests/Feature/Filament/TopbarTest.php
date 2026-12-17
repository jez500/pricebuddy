<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The topbar from the "Topbar component" design board.
 */
class TopbarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_the_quick_create_plus_button_is_gone(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('quick-create-component', false)
            ->assertSee('pb-topbar-add', false);
    }

    public function test_the_search_field_has_the_design_placeholder(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('placeholder="Search products, stores, URLs"', false);
    }

    public function test_cmd_k_focuses_the_search_and_spotlight_keeps_slash(): void
    {
        $this->assertSame(['mod+k'], Filament::getPanel('admin')->getGlobalSearchKeyBindings());
        $this->assertSame(['slash'], config('livewire-ui-spotlight.shortcuts'));
    }

    public function test_global_search_finds_a_product_by_its_url(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://shop.example/unique-listing-123', [10])
            ->create(['user_id' => $this->user->id, 'title' => 'Plain title']);

        $results = ProductResource::getGlobalSearchResults('unique-listing-123');

        $this->assertSame([$product->id], $results->map(fn ($result) => $result->url)->map(
            fn (string $url): int => (int) basename($url)
        )->all());
    }

    /**
     * On a phone the button shows only its icon, so it needs a label of its own.
     */
    public function test_the_add_product_button_has_an_accessible_name(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('aria-label="Add product"', false);
    }

    /**
     * The app adds a line to Filament's global-search translations. The label
     * must still be a real sentence, not the translation key.
     */
    public function test_the_search_field_has_a_readable_label(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('filament-panels::global-search.field.label', false)
            ->assertSee('Search products', false);
    }

    /**
     * Setting some global-search lines must not hide Filament's other lines,
     * such as the label of the results and the keyboard instructions.
     */
    public function test_the_other_search_lines_are_still_translated(): void
    {
        $this->assertSame('Global search results', __('filament-panels::global-search.results_label'));

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('filament-panels::global-search.', false);
    }
}
