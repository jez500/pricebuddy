<?php

namespace Tests\Feature\Widgets;

use App\Enums\StockStatus;
use App\Filament\Pages\HomeDashboard;
use App\Filament\Widgets\ProductStats;
use App\Jobs\UpdateAllPricesJob;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\PriceAlertNotification;
use App\Services\Dashboard\DashboardSections;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The dashboard content from the "Dashboard · desktop" design board.
 */
class DashboardContentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /**
     * A product with prices, a deal verdict and a fresh last check.
     *
     * @param  array<int, float>  $prices
     * @param  array<string, mixed>  $attributes
     */
    private function product(string $title, array $prices, string $verdictKey, float $score, array $attributes = []): Product
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://'.Str::slug($title).'.example/item', $prices)
            ->create(array_merge([
                'user_id' => $this->user->id,
                'title' => $title,
                'notify_price' => null,
                'notify_percent' => null,
            ], $attributes));

        $product->urls()->first()->prices()->latest('id')->first()->update(['created_at' => now()->subMinutes(10)]);
        $product->updatePriceCache();

        $insights = $product->insights_cache ?? [];
        $insights['dealScore'] = [
            'score' => $score, 'verdictKey' => $verdictKey, 'verdict' => ucfirst($verdictKey),
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ];
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        return $product->fresh();
    }

    public function test_header_counts_products_and_offers_check_all_now(): void
    {
        Bus::fake();
        $a = $this->product('Echo', [100, 80], 'great', 9);
        $b = $this->product('Mouse', [100, 120], 'pricey', 2);

        Livewire::test(HomeDashboard::class)
            ->assertSee('2 products')
            ->assertSee('Check all now')
            ->callAction('check_all')
            ->assertNotified();

        Bus::assertDispatched(UpdateAllPricesJob::class);
    }

    public function test_good_to_buy_summarizes_count_and_savings(): void
    {
        $this->product('Echo', [100, 80], 'great', 9);
        $this->product('Towels', [50, 40], 'good', 7);
        $this->product('Mouse', [100, 120], 'pricey', 2);

        $summary = (new DashboardSections($this->user))->buyNowSummary();

        $this->assertSame(2, $summary['count']);
        $this->assertEqualsWithDelta(15.0, $summary['savings'], 0.01);

        Livewire::test(ProductStats::class)
            ->assertSee('Good to buy now')
            ->assertSee('2 good deals right now')
            ->assertSee('Added together, their unit prices are')
            ->assertSee('See all deals')
            ->assertSeeHtml('activeTab=good');
    }

    public function test_needs_attention_lists_each_failed_listing(): void
    {
        $product = $this->product('Echo', [100, 80], 'great', 9);
        $product->urls()->first()->prices()->update(['created_at' => now()->subDays(3)]);
        $product->updatePriceCache();

        $rows = (new DashboardSections($this->user))->failedListings();

        $this->assertCount(1, $rows);
        $this->assertSame('Echo', $rows[0]['title']);

        Livewire::test(ProductStats::class)
            ->assertSee('Needs attention')
            ->assertSee('1 listing failed its last check')
            ->assertDontSee('last good price')
            ->assertSeeHtml('aria-expanded="false"')
            ->call('togglePanel', 'needs_attention')
            ->assertSee('last good price')
            ->assertSee('Fix');
    }

    public function test_alerts_show_only_this_weeks_price_and_stock_alerts(): void
    {
        $this->user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => PriceAlertNotification::class,
            'data' => ['title' => 'Echo is A$49.00', 'body' => 'Your target is A$50.00'],
        ]);
        $this->user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => PriceAlertNotification::class,
            'data' => ['title' => 'Old alert', 'body' => 'Old'],
            'created_at' => now()->subDays(10),
        ]);

        $alerts = (new DashboardSections($this->user))->recentAlerts();

        $this->assertCount(1, $alerts);

        $this->product('Echo', [100, 80], 'great', 9);

        Livewire::test(ProductStats::class)
            ->assertSee('Price and stock alerts')
            ->assertSee('1 this week')
            ->assertDontSee('Echo is A$49.00')
            ->call('togglePanel', 'alerts')
            ->assertSee('Echo is A$49.00')
            ->assertDontSee('Old alert');
    }

    public function test_watchlist_chips_count_and_filter_the_cards(): void
    {
        $good = $this->product('Echo', [100, 80], 'great', 9);
        $pricey = $this->product('Mouse', [100, 120], 'pricey', 2);

        Livewire::test(ProductStats::class)
            ->assertSee('Watchlist')
            ->assertSee('Good to buy')
            ->assertSee('Pricey')
            ->assertSeeHtml('data-product-id="'.$pricey->id.'"')
            ->call('setSegment', 'good')
            ->assertSet('segment', 'good')
            ->assertSeeHtml('data-product-id="'.$good->id.'"')
            ->assertDontSeeHtml('data-product-id="'.$pricey->id.'"');
    }

    public function test_watchlist_groups_by_verdict_and_sorts_by_name(): void
    {
        $tag = Tag::factory()->create(['user_id' => $this->user->id, 'name' => 'Tech']);
        $echo = $this->product('Zeta Echo', [100, 80], 'great', 9);
        $mouse = $this->product('Alpha Mouse', [100, 120], 'pricey', 2);
        $echo->tags()->attach($tag);
        $mouse->tags()->attach($tag);

        $component = Livewire::test(ProductStats::class)->set('groupBy', 'verdict');
        $headings = collect($component->instance()->getViewData()['groups'])->pluck('heading')->all();
        $this->assertSame(['Good to buy', 'Pricey'], $headings);

        $component->set('groupBy', 'none')->set('sortBy', 'name');
        $groups = $component->instance()->getViewData()['groups'];
        $this->assertCount(1, $groups);
        $this->assertSame([$mouse->id, $echo->id], collect($groups[0]['products'])->pluck('id')->all());
    }

    public function test_a_good_price_that_is_out_of_stock_is_not_in_good_to_buy(): void
    {
        $inStock = $this->product('Echo', [100, 80], 'great', 9);
        $outOfStock = $this->product('Dot', [100, 80], 'great', 9);
        $outOfStock->urls()->update(['availability' => StockStatus::OutOfStock]);
        $outOfStock->updatePriceCache();

        $groups = collect(Livewire::test(ProductStats::class)->set('groupBy', 'verdict')->instance()->getViewData()['groups'])
            ->mapWithKeys(fn (array $group): array => [$group['heading'] => collect($group['products'])->pluck('id')->all()]);

        $this->assertSame([$inStock->id], $groups['Good to buy']);
        $this->assertSame([$outOfStock->id], $groups['Good price, out of stock']);
    }

    public function test_watchlist_only_allows_known_options(): void
    {
        Livewire::test(ProductStats::class)
            ->set('groupBy', 'bogus')
            ->set('sortBy', 'bogus')
            ->call('setSegment', 'bogus')
            ->assertSet('groupBy', 'tag')
            ->assertSet('sortBy', 'mine')
            ->assertSet('segment', 'all');
    }

    public function test_card_badge_uses_the_short_verdict_label(): void
    {
        $product = $this->product('Echo', [100, 80], 'wait', 1);
        $insights = $product->insights_cache;
        $insights['dealScore']['verdict'] = "Wait — it's expensive right now";
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('>Wait<span class="sr-only">')
            ->assertSeeHtml('title="Wait — it&#039;s expensive right now"');
    }

    /**
     * The dashboard shows only favourite products, so every count on it uses
     * the same set as the watchlist chips.
     */
    public function test_counts_use_only_favourite_products(): void
    {
        $this->product('Echo', [100, 80], 'great', 9);
        $this->product('Towels', [50, 40], 'good', 7, ['favourite' => false]);

        $summary = (new DashboardSections($this->user))->buyNowSummary();

        $this->assertSame(1, $summary['count']);
        $this->assertSame(1, (new DashboardSections($this->user))->statBar()['tracked']);

        Livewire::test(HomeDashboard::class)
            ->assertSee('1 product')
            ->assertDontSee('2 products');
    }

    /**
     * "Too early" means there is no verdict yet, so the pill does not read out
     * the verdict sentence. It explains why there is no verdict.
     */
    public function test_too_early_pill_does_not_repeat_the_verdict(): void
    {
        $product = $this->product('Echo', [100, 80], 'great', 9);
        $insights = $product->insights_cache;
        $insights['dealScore']['lowConfidence'] = true;
        $insights['dealScore']['verdict'] = 'Great time to buy';
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        Livewire::test(ProductStats::class)
            ->assertSeeHtml('data-verdict-tone="unknown"')
            ->assertSeeHtml('title="Not enough price history for a verdict yet"')
            ->assertDontSeeHtml('<span class="sr-only">: Great time to buy</span>');
    }

    public function test_pricey_chip_matches_the_pricey_pill(): void
    {
        $this->product('Mouse', [100, 120], 'pricey', 2);

        Livewire::test(ProductStats::class)
            ->assertSee('Pricey')
            ->assertDontSee('Above usual');
    }

    public function test_customize_uses_the_panel_name_and_a_neutral_save(): void
    {
        $page = Livewire::test(HomeDashboard::class)
            ->mountAction('customize')
            ->assertMountedActionModalSee('Good to buy now')
            ->assertMountedActionModalSee('In-stock products with a good or great price.')
            ->assertMountedActionModalSee('Price and stock alerts')
            ->assertMountedActionModalDontSee("What's good to buy now")
            ->instance();

        $this->assertSame('gray', $page->getMountedAction()->getModalSubmitAction()->getColor());
        $this->assertSame(Width::Medium, $page->getMountedAction()->getModalWidth());
    }

    /**
     * The panel names the kind of alert it counts, and with nothing to show it
     * is plain text, not a button that opens nothing.
     */
    public function test_the_alerts_panel_without_alerts_is_not_a_toggle(): void
    {
        $this->product('Echo', [100, 80], 'great', 9);

        Livewire::test(ProductStats::class)
            ->assertSee('Price and stock alerts')
            ->assertSee('None this week')
            ->assertDontSeeHtml('aria-controls="pb-alerts-rows"');
    }

    /**
     * "Alerts" on the bell and the panel means a notification. The chip means a
     * product with an alert set up on its Alerts tab, so it says that.
     */
    public function test_the_alert_chip_is_named_has_alert(): void
    {
        $this->product('Echo', [100, 80], 'great', 9, ['notify_price' => 50]);

        Livewire::test(ProductStats::class)
            ->assertSee('Has alert')
            ->assertDontSeeHtml('>Alerts<');
    }

    /**
     * On a phone the header actions sit in a bar at the bottom of the screen.
     * The bar holds Add product and a menu. Check all now and Customize go in
     * the menu.
     */
    public function test_the_phone_action_bar_leads_with_add_product(): void
    {
        $this->product('Echo', [100, 80], 'great', 9);

        $html = Livewire::test(HomeDashboard::class)->html();

        $this->assertMatchesRegularExpression('/href="[^"]*\/admin\/products\/create"[^>]*pb-phone-only|pb-phone-only[^>]*href="[^"]*\/admin\/products\/create"/s', $html);
        $this->assertSame(2, substr_count($html, 'pb-desktop-only'));
        $this->assertStringContainsString('pb-phone-only pb-phone-menu', $html);
    }
}
