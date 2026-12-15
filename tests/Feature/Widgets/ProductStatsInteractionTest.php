<?php

namespace Tests\Feature\Widgets;

use ReflectionProperty;
use App\Filament\Widgets\ProductStats;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Services\Dashboard\DashboardLayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\DealScoreTrait;

class ProductStatsInteractionTest extends TestCase
{
    use DealScoreTrait, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_reorder_products_persists_weights(): void
    {
        $a = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);
        $b = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);
        $c = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);

        Livewire::test(ProductStats::class)->call('reorderProducts', [$c->id, $a->id, $b->id]);

        $this->assertSame(0, $c->fresh()->weight);
        $this->assertSame(1, $a->fresh()->weight);
        $this->assertSame(2, $b->fresh()->weight);
    }

    public function test_reorder_products_ignores_foreign_products(): void
    {
        $mine = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 5]);
        $theirs = Product::factory()->create(['user_id' => User::factory()->create()->id, 'weight' => 9]);

        Livewire::test(ProductStats::class)->call('reorderProducts', [$theirs->id, $mine->id]);

        $this->assertSame(9, $theirs->fresh()->weight); // untouched
        $this->assertSame(0, $mine->fresh()->weight);   // theirs skipped without increment, mine is first owned id
    }

    public function test_reorder_categories_persists_order(): void
    {
        Livewire::test(ProductStats::class)->call('reorderCategories', ['3-7', '12', 'uncategorized']);

        $this->assertSame(['3-7', '12', 'uncategorized'], (new DashboardLayoutService($this->user->fresh()))->categoryOrder());
    }

    public function test_move_product_to_category_replaces_tags(): void
    {
        $from = Tag::factory()->create(['user_id' => $this->user->id]);
        $to = Tag::factory()->create(['user_id' => $this->user->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $product->tags()->attach($from);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $to->id, [$product->id]);

        $this->assertSame([$to->id], $product->fresh()->tags->pluck('id')->all());
    }

    public function test_move_product_to_multi_tag_category_syncs_full_set(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $t1 = Tag::factory()->create(['user_id' => $this->user->id]);
        $t2 = Tag::factory()->create(['user_id' => $this->user->id]);
        $signature = collect([$t1->id, $t2->id])->sort()->values()->implode('-');

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, $signature, [$product->id]);

        $this->assertEqualsCanonicalizing([$t1->id, $t2->id], $product->fresh()->tags->pluck('id')->all());
    }

    public function test_move_product_to_uncategorized_clears_tags(): void
    {
        $tag = Tag::factory()->create(['user_id' => $this->user->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $product->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, 'uncategorized', [$product->id]);

        $this->assertCount(0, $product->fresh()->tags);
    }

    public function test_move_product_reweights_destination_order(): void
    {
        $to = Tag::factory()->create(['user_id' => $this->user->id]);
        $a = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);
        $moved = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);
        $b = Product::factory()->create(['user_id' => $this->user->id, 'weight' => 0]);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $moved->id, (string) $to->id, [$a->id, $moved->id, $b->id]);

        $this->assertSame(0, $a->fresh()->weight);
        $this->assertSame(1, $moved->fresh()->weight);
        $this->assertSame(2, $b->fresh()->weight);
        $this->assertSame([$to->id], $moved->fresh()->tags->pluck('id')->all());
    }

    public function test_move_product_ignores_foreign_product(): void
    {
        $theirs = Product::factory()->create(['user_id' => User::factory()->create()->id]);
        $myTag = Tag::factory()->create(['user_id' => $this->user->id]);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $theirs->id, (string) $myTag->id, [$theirs->id]);

        $this->assertCount(0, $theirs->fresh()->tags);
    }

    public function test_move_product_ignores_foreign_tag_in_signature(): void
    {
        $foreignTag = Tag::factory()->create(['user_id' => User::factory()->create()->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $foreignTag->id, [$product->id]);

        // Foreign tag is filtered out, so the product ends up uncategorised
        // rather than attached to another user's tag.
        $this->assertCount(0, $product->fresh()->tags);
    }

    public function test_product_lists_share_sortable_group_for_cross_category_drops(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('x-sortable-group="products"')
            ->assertSeeHtml('$wire.moveProductToCategory(');
    }

    public function test_toggle_collapse_persists(): void
    {
        Livewire::test(ProductStats::class)->call('toggleCategoryCollapse', '3-7');

        $this->assertTrue((new DashboardLayoutService($this->user->fresh()))->isCategoryCollapsed('3-7'));
    }

    public function test_buy_now_section_renders_when_visible(): void
    {
        $product = Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 100.0,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]);
        $this->setDealScore($product, ['score' => 9.0, 'verdictKey' => 'great', 'verdict' => 'Great time to buy', 'isAllTimeLow' => true, 'lowConfidence' => false]);

        Livewire::test(ProductStats::class)->assertSee('Great time to buy');
    }

    public function test_hidden_section_not_rendered(): void
    {
        // stat_bar is hidden by default, so its stats must not render.
        Livewire::test(ProductStats::class)->assertDontSee('Potential savings');
    }

    /**
     * A product card with a cached negative verdict ("wait") shows a
     * danger-coloured badge, never the success colour of a great deal.
     */
    public function test_a_card_shows_a_negative_verdict_as_a_danger_badge(): void
    {
        $product = Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'paused' => false,
            'current_price' => 100.0,
            'price_cache' => [[
                'price' => 100.0,
                'date' => now()->toDateString(),
                'history' => [],
                'last_scrape' => now()->subDays(2)->toDateTimeString(),
            ]],
        ]);
        $this->setDealScore($product, [
            'score' => 3.0,
            'verdictKey' => 'wait',
            'verdict' => "Wait — it's expensive right now",
            'isAllTimeLow' => false,
            'lowConfidence' => false,
        ]);

        Livewire::test(ProductStats::class)
            ->assertSee("Wait — it's expensive right now")
            ->assertSeeHtml('data-verdict-tone="wait"')
            ->assertDontSeeHtml('data-verdict-tone="great"');
    }

    public function test_category_group_exposes_collapse_control(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('wire:click="toggleCategoryCollapse(\''.$tag->id.'\')"')
            // Collapse control is announced to assistive tech: labelled, with state + target.
            ->assertSeeHtml('aria-expanded="true"')
            ->assertSeeHtml('aria-controls="cat-grid-'.$tag->id.'"')
            ->assertSeeHtml('aria-label="Collapse Alpha"');
    }

    public function test_collapsed_category_grid_is_hidden(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        (new DashboardLayoutService($this->user))->toggleCategoryCollapse((string) $tag->id);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('data-category-signature="'.$tag->id.'"')
            ->assertSeeHtml('class="pb-dash-grid hidden"');
    }

    /**
     * A large dashboard spends most of its time on cards. A collapsed group does
     * not show its cards, so it does not render them. They render when the group
     * opens again.
     */
    public function test_a_collapsed_group_does_not_render_its_cards(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'title' => 'Collapsed card product', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        (new DashboardLayoutService($this->user))->toggleCategoryCollapse((string) $tag->id);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('<span class="pb-dash-group__count">1</span>')
            ->assertDontSeeHtml('wire:key="prod-'.$p->id.'"')
            ->call('toggleCategoryCollapse', (string) $tag->id)
            ->assertSeeHtml('wire:key="prod-'.$p->id.'"');
    }

    /**
     * The dashboard page appears first, and the widget with the cards loads after it.
     */
    public function test_the_watchlist_widget_loads_after_the_page(): void
    {
        $this->assertTrue((new ReflectionProperty(ProductStats::class, 'isLazy'))->getValue());
    }

    public function test_category_group_exposes_sortable_containers(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('x-sortable')
            ->assertSeeHtml('x-on:end.stop="$wire.reorderCategories($event.target.sortable.toArray())"')
            ->assertSeeHtml('$wire.reorderProducts($event.to.sortable.toArray())')
            ->assertSeeHtml('data-category-signature="'.$tag->id.'"')
            ->assertSeeHtml('data-product-id="'.$p->id.'"')
            ->assertSeeHtml('x-sortable-item="'.$tag->id.'"')
            ->assertSeeHtml('x-sortable-item="'.$p->id.'"');
    }

    public function test_buy_now_verdict_renders_as_success_badge(): void
    {
        $this->setDealScore(Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 100.0,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]), [
            'score' => 9.0, 'verdictKey' => 'great', 'verdict' => 'Great time to buy',
            'isAllTimeLow' => true, 'lowConfidence' => false,
        ]);

        Livewire::test(ProductStats::class)
            ->assertSee('Great time to buy')
            ->assertSeeHtml('data-verdict-tone="great"');
    }

    public function test_section_header_has_no_hide_button(): void
    {
        $this->setDealScore(Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 100.0,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]), [
            'score' => 9.0, 'verdictKey' => 'great', 'verdict' => 'Great time to buy',
            'isAllTimeLow' => true, 'lowConfidence' => false,
        ]);

        Livewire::test(ProductStats::class)
            ->assertDontSeeHtml('class="ml-auto text-xs text-gray-400 hover:text-gray-600"');
    }

    public function test_product_image_is_the_drag_handle(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('pb-thumb pb-thumb--md pb-card__drag');
    }

    public function test_smart_section_card_is_not_draggable(): void
    {
        // The product shows in the "Good to buy now" panel and in its watchlist
        // group. Only the watchlist card has the drag handle.
        $this->setDealScore(Product::factory()->create([
            'user_id' => $this->user->id,
            'favourite' => true,
            'status' => 'p',
            'current_price' => 100.0,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]), [
            'score' => 9.0, 'verdictKey' => 'great', 'verdict' => 'Great time to buy',
            'isAllTimeLow' => true, 'lowConfidence' => false,
        ]);

        $html = Livewire::test(ProductStats::class)
            ->assertSee('Great time to buy')
            ->html();

        $this->assertSame(1, substr_count($html, 'pb-card__drag'));
    }

    public function test_category_drag_handle_is_heading_icon_and_text_only(): void
    {
        $tag = Tag::factory()->create(['name' => 'Alpha', 'weight' => 10, 'user_id' => $this->user->id]);
        $p = Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);
        $p->tags()->attach($tag);

        Livewire::test(ProductStats::class)
            // The drag handle is the inner span (icon + text) carrying the resize cursor.
            ->assertSeeHtml('x-sortable-handle')
            ->assertSeeHtml('class="pb-dash-group__name cursor-ns-resize"')
            // The <h3> heading row itself does not carry the resize cursor / handle.
            ->assertDontSeeHtml('pb-dash-group__head cursor-ns-resize')
            // The collapse chevron stays outside the handle.
            ->assertSeeHtml('wire:click="toggleCategoryCollapse(\''.$tag->id.'\')"')
            ->assertSeeHtml('class="pb-dash-group__toggle"')
            ->assertDontSeeHtml('Drag to reorder');
    }

    /**
     * With "Group by: None" the grid is one group, "all". Its collapse button
     * stores the "all" state, and the grid reads it back.
     */
    public function test_the_ungrouped_grid_collapses_and_expands(): void
    {
        Product::factory()->create(['user_id' => $this->user->id, 'favourite' => true, 'status' => 'p', 'price_cache' => [['price' => 1, 'date' => now()->toDateString(), 'history' => []]]]);

        $component = Livewire::test(ProductStats::class)
            ->set('groupBy', 'none')
            ->call('toggleCategoryCollapse', 'all')
            ->assertSeeHtml('class="pb-dash-grid hidden"');

        $component->call('toggleCategoryCollapse', 'all')
            ->assertDontSeeHtml('class="pb-dash-grid hidden"');
    }

    /**
     * A drag into another group replaces the tags, so it says so and offers Undo.
     */
    public function test_move_product_to_category_notifies_with_undo(): void
    {
        $from = Tag::factory()->create(['user_id' => $this->user->id, 'name' => 'Tech']);
        $to = Tag::factory()->create(['user_id' => $this->user->id, 'name' => 'Booze']);
        $product = Product::factory()->create(['user_id' => $this->user->id, 'title' => 'Mouse']);
        $product->tags()->attach($from);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $to->id, [$product->id])
            ->assertNotified('Moved Mouse to Booze');
    }

    public function test_undo_product_move_restores_the_old_tags(): void
    {
        $from = Tag::factory()->create(['user_id' => $this->user->id]);
        $to = Tag::factory()->create(['user_id' => $this->user->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $product->tags()->attach($from);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $to->id, [$product->id])
            ->call('undoProductMove', $product->id, [$from->id]);

        $this->assertSame([$from->id], $product->fresh()->tags->pluck('id')->all());
    }

    public function test_undo_product_move_ignores_foreign_products_and_tags(): void
    {
        $other = User::factory()->create();
        $theirTag = Tag::factory()->create(['user_id' => $other->id]);
        $theirs = Product::factory()->create(['user_id' => $other->id]);
        $myTag = Tag::factory()->create(['user_id' => $this->user->id]);
        $mine = Product::factory()->create(['user_id' => $this->user->id]);
        $mine->tags()->attach($myTag);

        Livewire::test(ProductStats::class)
            ->call('undoProductMove', $theirs->id, [$myTag->id])
            ->call('undoProductMove', $mine->id, [$theirTag->id, $myTag->id]);

        $this->assertSame([], $theirs->fresh()->tags->pluck('id')->all());
        $this->assertSame([$myTag->id], $mine->fresh()->tags->pluck('id')->all());
    }

    /**
     * An Undo from an older move does not overwrite a newer move. It leaves
     * the tags as they are and says why.
     */
    public function test_undo_of_an_older_move_leaves_a_newer_move_in_place(): void
    {
        $a = Tag::factory()->create(['user_id' => $this->user->id]);
        $b = Tag::factory()->create(['user_id' => $this->user->id]);
        $c = Tag::factory()->create(['user_id' => $this->user->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $product->tags()->attach($a);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $b->id, [$product->id])
            ->call('moveProductToCategory', $product->id, (string) $c->id, [$product->id])
            ->call('undoProductMove', $product->id, [$a->id], [$b->id])
            ->assertNotified(__('Not undone'));

        $this->assertSame([$c->id], $product->fresh()->tags->pluck('id')->all());
    }

    public function test_undo_of_the_latest_move_restores_its_tags(): void
    {
        $a = Tag::factory()->create(['user_id' => $this->user->id]);
        $b = Tag::factory()->create(['user_id' => $this->user->id]);
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $product->tags()->attach($a);

        Livewire::test(ProductStats::class)
            ->call('moveProductToCategory', $product->id, (string) $b->id, [$product->id])
            ->call('undoProductMove', $product->id, [$a->id], [$b->id]);

        $this->assertSame([$a->id], $product->fresh()->tags->pluck('id')->all());
    }
}
