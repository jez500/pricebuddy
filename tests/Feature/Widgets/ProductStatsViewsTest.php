<?php

namespace Tests\Feature\Widgets;

use App\Filament\Widgets\ProductStats;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Services\Dashboard\DashboardLayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The list and gallery views of the watchlist, the "from" price in a group
 * heading, and the buttons that expand or collapse all groups.
 */
class ProductStatsViewsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_cards_are_the_default_view(): void
    {
        $product = $this->favouriteProduct();

        Livewire::test(ProductStats::class)
            ->assertSet('viewMode', DashboardLayoutService::VIEW_CARDS)
            ->assertSeeHtml('wire:key="prod-'.$product->id.'"')
            ->assertSeeHtml('pb-card__head')
            ->assertDontSeeHtml('pb-dash-item')
            ->assertDontSeeHtml('pb-dash-tile');
    }

    public function test_the_list_view_renders_rows_and_is_remembered(): void
    {
        $product = $this->favouriteProduct(title: 'Listed pasta maker');

        Livewire::test(ProductStats::class)
            ->set('viewMode', DashboardLayoutService::VIEW_LIST)
            ->assertSee('Listed pasta maker')
            ->assertSeeHtml('pb-dash-grid pb-dash-grid--list')
            ->assertSeeHtml('wire:key="prod-'.$product->id.'-list"')
            ->assertSeeHtml('pb-dash-item__title')
            ->assertDontSeeHtml('pb-card__head');

        $this->assertSame(DashboardLayoutService::VIEW_LIST, (new DashboardLayoutService($this->user->fresh()))->viewMode());

        // A new visit starts in the stored view.
        Livewire::test(ProductStats::class)
            ->assertSet('viewMode', DashboardLayoutService::VIEW_LIST)
            ->assertSeeHtml('pb-dash-item__title');
    }

    public function test_the_gallery_view_renders_tiles_with_the_unit(): void
    {
        $this->favouriteProduct([[
            'price' => 12, 'unit_price' => 4, 'price_factor' => 3, 'unit_of_measure' => 'kg',
            'currency' => 'EUR', 'date' => now()->toDateString(),
        ]], 'Gallery pasta');

        Livewire::test(ProductStats::class)
            ->set('viewMode', DashboardLayoutService::VIEW_GALLERY)
            ->assertSee('Gallery pasta')
            ->assertSeeHtml('pb-dash-grid pb-dash-grid--gallery')
            ->assertSeeHtml('pb-dash-tile__title')
            ->assertSee('per kg')
            ->assertDontSeeHtml('pb-card__head');
    }

    /**
     * An unavailable listing that keeps its price shows its stock status in the gallery, as in the list.
     */
    public function test_the_gallery_tile_shows_the_stock_status_of_an_unavailable_price(): void
    {
        $this->favouriteProduct([[
            'price' => 12, 'currency' => 'EUR', 'availability' => 'out_of_stock', 'date' => now()->toDateString(),
        ]], 'Sold out pasta');

        Livewire::test(ProductStats::class)
            ->set('viewMode', DashboardLayoutService::VIEW_GALLERY)
            ->assertSee('Sold out pasta')
            ->assertSeeHtml('pb-dash-tile__stock');
    }

    public function test_an_unknown_view_falls_back_to_cards(): void
    {
        $this->favouriteProduct();

        Livewire::test(ProductStats::class)
            ->set('viewMode', 'table')
            ->assertSet('viewMode', DashboardLayoutService::VIEW_CARDS)
            ->assertSeeHtml('pb-card__head');

        $this->assertSame(DashboardLayoutService::VIEW_CARDS, (new DashboardLayoutService($this->user->fresh()))->viewMode());
    }

    /**
     * The view only changes how a product looks. Group, sort and filter work
     * the same in every view.
     */
    public function test_a_view_works_with_group_sort_and_filter(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'user_id' => $this->user->id]);
        $this->favouriteProduct(title: 'Zebra mug')->tags()->attach($tag);
        $this->favouriteProduct(title: 'Apple mug')->tags()->attach($tag);
        $paused = $this->favouriteProduct(title: 'Paused mug');
        $paused->update(['paused' => true]);

        Livewire::test(ProductStats::class)
            ->set('viewMode', DashboardLayoutService::VIEW_LIST)
            ->set('groupBy', 'none')
            ->set('sortBy', 'name')
            ->assertSeeInOrder(['Apple mug', 'Paused mug', 'Zebra mug'])
            ->call('setSegment', 'paused')
            ->assertSee('Paused mug')
            ->assertDontSee('Apple mug')
            ->assertSeeHtml('pb-dash-item__title');
    }

    /**
     * A drag changes the stored order, so it is only on offer where the cards
     * offer it. The thumbnail is the handle, as on the card.
     */
    public function test_rows_and_tiles_are_draggable_only_in_the_users_own_order(): void
    {
        $this->favouriteProduct();

        Livewire::test(ProductStats::class)
            ->set('viewMode', DashboardLayoutService::VIEW_LIST)
            ->assertSeeHtml('x-sortable-handle')
            ->set('sortBy', 'name')
            ->assertDontSeeHtml('x-sortable-handle')
            ->set('sortBy', 'mine')
            ->set('viewMode', DashboardLayoutService::VIEW_GALLERY)
            ->assertSeeHtml('pb-card__drag');
    }

    public function test_a_group_heading_shows_the_lowest_price(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'user_id' => $this->user->id]);

        foreach ([30.5, 12.25, 99] as $price) {
            $this->favouriteProduct([['price' => $price, 'currency' => 'EUR', 'date' => now()->toDateString()]])->tags()->attach($tag);
        }

        $lowest = ProductStats::lowestPriceFormatted(Product::all());

        $this->assertStringContainsString('12.25', (string) $lowest);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('<span class="pb-dash-group__from">'.e(__('from :price', ['price' => $lowest])).'</span>');
    }

    /**
     * The heading counts what the group shows, so its price follows the filter.
     */
    public function test_the_lowest_price_follows_the_filter(): void
    {
        $cheap = $this->favouriteProduct([['price' => 5, 'currency' => 'EUR', 'date' => now()->toDateString()]]);
        $paused = $this->favouriteProduct([['price' => 20, 'currency' => 'EUR', 'date' => now()->toDateString()]]);
        $paused->update(['paused' => true]);

        $all = ProductStats::lowestPriceFormatted(collect([$cheap, $paused]));
        $pausedOnly = ProductStats::lowestPriceFormatted(collect([$paused]));

        Livewire::test(ProductStats::class)
            ->assertSee(__('from :price', ['price' => $all]))
            ->call('setSegment', 'paused')
            ->assertSee(__('from :price', ['price' => $pausedOnly]))
            ->assertDontSee(__('from :price', ['price' => $all]));
    }

    public function test_the_lowest_price_skips_listings_without_a_price_or_stock(): void
    {
        $products = collect([
            $this->favouriteProduct([
                ['price' => 0, 'currency' => 'EUR', 'date' => now()->toDateString()],
                ['price' => 3, 'currency' => 'EUR', 'availability' => 'out_of_stock', 'date' => now()->toDateString()],
                ['price' => 12, 'currency' => 'EUR', 'date' => now()->toDateString()],
            ]),
            $this->favouriteProduct([['price' => 20, 'currency' => 'EUR', 'date' => now()->toDateString()]]),
        ]);

        $this->assertStringContainsString('12.00', (string) ProductStats::lowestPriceFormatted($products));
    }

    public function test_there_is_no_lowest_price_for_mixed_currencies(): void
    {
        // Two products in two currencies.
        $this->assertNull(ProductStats::lowestPriceFormatted(collect([
            $this->favouriteProduct([['price' => 10, 'currency' => 'EUR', 'date' => now()->toDateString()]]),
            $this->favouriteProduct([['price' => 5, 'currency' => 'USD', 'date' => now()->toDateString()]]),
        ])));

        // One product with listings in two currencies.
        $this->assertNull(ProductStats::lowestPriceFormatted(collect([
            $this->favouriteProduct([
                ['price' => 5, 'currency' => 'USD', 'date' => now()->toDateString()],
                ['price' => 10, 'currency' => 'EUR', 'date' => now()->toDateString()],
            ]),
        ])));

        Livewire::test(ProductStats::class)->assertDontSeeHtml('pb-dash-group__from');
    }

    /**
     * A unit price shows its unit. Prices per different units do not compare, so there is no lowest price.
     */
    public function test_the_lowest_price_shows_its_unit_and_needs_one_unit(): void
    {
        $perKg = fn (float $price): array => ['price' => $price * 2, 'unit_price' => $price, 'price_factor' => 2, 'unit_of_measure' => 'kg', 'currency' => 'EUR', 'date' => now()->toDateString()];

        $this->assertStringContainsString('per kg', (string) ProductStats::lowestPriceFormatted(collect([
            $this->favouriteProduct([$perKg(5)]),
            $this->favouriteProduct([$perKg(7)]),
        ])));

        $this->assertNull(ProductStats::lowestPriceFormatted(collect([
            $this->favouriteProduct([$perKg(5)]),
            $this->favouriteProduct([['price' => 20, 'currency' => 'EUR', 'date' => now()->toDateString()]]),
        ])));
    }

    public function test_collapse_all_and_expand_all_change_the_shown_groups(): void
    {
        $alpha = Tag::factory()->create(['name' => 'Alpha', 'user_id' => $this->user->id]);
        $beta = Tag::factory()->create(['name' => 'Beta', 'user_id' => $this->user->id]);
        $this->favouriteProduct()->tags()->attach($alpha);
        $this->favouriteProduct()->tags()->attach($beta);

        // A group of another grouping keeps its state.
        (new DashboardLayoutService($this->user))->toggleCategoryCollapse('verdict-none');

        $component = Livewire::test(ProductStats::class)
            ->assertSeeHtml('wire:click="collapseAllCategories"')
            ->call('collapseAllCategories')
            ->assertDontSeeHtml('wire:key="prod-');

        $layout = new DashboardLayoutService($this->user->fresh());
        $this->assertTrue($layout->isCategoryCollapsed((string) $alpha->id));
        $this->assertTrue($layout->isCategoryCollapsed((string) $beta->id));
        $this->assertTrue($layout->isCategoryCollapsed('verdict-none'));

        $component->call('expandAllCategories')->assertSeeHtml('wire:key="prod-');

        $layout = new DashboardLayoutService($this->user->fresh());
        $this->assertFalse($layout->isCategoryCollapsed((string) $alpha->id));
        $this->assertFalse($layout->isCategoryCollapsed((string) $beta->id));
        $this->assertTrue($layout->isCategoryCollapsed('verdict-none'));
    }

    public function test_one_group_has_no_buttons_for_all_groups(): void
    {
        $this->favouriteProduct();

        Livewire::test(ProductStats::class)
            ->assertDontSeeHtml('wire:click="collapseAllCategories"')
            ->assertDontSeeHtml('wire:click="expandAllCategories"');
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $priceCache
     */
    private function favouriteProduct(?array $priceCache = null, ?string $title = null): Product
    {
        return Product::factory()->create([
            'user_id' => $this->user->id,
            'favourite' => true,
            'status' => 'p',
            'price_cache' => $priceCache ?? [['price' => 1, 'date' => now()->toDateString()]],
            ...($title !== null ? ['title' => $title] : []),
        ]);
    }
}
