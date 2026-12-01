<?php

namespace Tests\Feature\Widgets;

use App\Filament\Widgets\ProductStats;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The watchlist toolbar: a filter dropdown, and a "View" dropdown that holds
 * group, sort, view mode and the expand and collapse buttons.
 */
class WatchlistToolbarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function product(): Product
    {
        return Product::factory()->create([
            'user_id' => $this->user->id,
            'favourite' => true,
            'paused' => false,
            'status' => 'p',
            'price_cache' => [['price' => 1, 'date' => now()->toDateString()]],
        ]);
    }

    private function products(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->product();
        }
    }

    public function test_the_heading_has_no_summary_line(): void
    {
        $this->products(3);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('<h2 id="pb-watchlist" class="pb-dash-watch__title">Watchlist</h2>')
            ->assertDontSeeHtml('pb-dash-watch__summary');
    }

    public function test_the_filter_is_a_dropdown_left_of_the_view_menu(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertSeeHtmlInOrder(['pb-dash-watch__actions', 'pb-dash-filter', 'pb-dash-view'])
            ->assertSeeHtml('wire:key="pb-dash-filter.panel"')
            ->assertDontSeeHtml('pb-dash-tabs');
    }

    public function test_the_filter_button_shows_the_active_filter(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertSeeHtmlInOrder(['pb-dash-filter__trigger', 'All'])
            ->call('setSegment', 'good')
            ->assertSet('segment', 'good')
            ->assertSeeHtmlInOrder(['pb-dash-filter__trigger', 'Good to buy']);
    }

    public function test_the_filter_menu_checks_the_active_item_and_closes_on_pick(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('role="menu"')
            ->assertSeeHtmlInOrder(['role="menuitemradio"', 'aria-checked="true"', 'All'])
            ->assertSeeHtml("wire:click=\"setSegment('all')\"")
            ->assertSeeHtml('x-on:click="close()"');
    }

    public function test_a_filter_with_no_products_is_hidden_unless_it_is_active(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertSee('All')
            ->assertDontSeeHtml("setSegment('paused')")
            ->call('setSegment', 'paused')
            ->assertSeeHtml("setSegment('paused')");
    }

    public function test_the_view_menu_holds_group_sort_and_view_mode(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('pb-dash-view')
            ->assertSeeHtmlInOrder(['pb-dash-view__trigger', 'wire:ignore', 'View'])
            ->assertSeeHtmlInOrder(['Group by', 'wire:model.live="groupBy"', 'value="tag"', 'value="verdict"', 'value="none"'])
            ->assertSeeHtmlInOrder(['Sort', 'wire:model.live="sortBy"'])
            ->assertSeeHtmlInOrder(['Show as', 'wire:model.live="viewMode"', 'value="cards"', 'value="list"', 'value="gallery"'])
            ->assertSeeHtmlInOrder(['wire:ignore.self', 'wire:key="pb-dash-view.panel"'])
            ->assertDontSeeHtml('id="pb-group-by"')
            ->assertDontSeeHtml('id="pb-view-mode"');
    }

    public function test_the_view_menu_has_expand_and_collapse_all_for_two_groups_or_more(): void
    {
        $tea = Tag::factory()->create(['user_id' => $this->user->id, 'name' => 'Tea']);
        $coffee = Tag::factory()->create(['user_id' => $this->user->id, 'name' => 'Coffee']);
        $this->product()->tags()->attach($tea);
        $this->product()->tags()->attach($coffee);

        Livewire::test(ProductStats::class)
            ->assertSeeHtmlInOrder(['pb-dash-view', 'wire:click="expandAllCategories"', 'wire:click="collapseAllCategories"']);
    }

    public function test_the_view_menu_hides_expand_and_collapse_all_for_one_group(): void
    {
        $this->products(2);

        Livewire::test(ProductStats::class)
            ->assertDontSeeHtml('wire:click="collapseAllCategories"');
    }
}
