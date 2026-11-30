<?php

namespace Tests\Feature\Services\Dashboard;

use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\Dashboard\DashboardSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\DealScoreTrait;

class DashboardSectionsTest extends TestCase
{
    use DealScoreTrait, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /**
     * Build a product whose materialized deal score equals the given value.
     */
    private function productWithDealScore(float $score, bool $isAllTimeLow = false): Product
    {
        $product = Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 100.0,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]);

        return $this->setDealScore($product, [
            'score' => $score,
            'verdictKey' => $score >= 8 ? 'great' : ($score >= 6 ? 'good' : 'average'),
            'verdict' => 'test',
            'isAllTimeLow' => $isAllTimeLow,
            'lowConfidence' => false,
        ]);
    }

    public function test_buy_now_includes_only_score_six_and_above(): void
    {
        $good = $this->productWithDealScore(7.0);
        $this->productWithDealScore(4.0); // excluded

        $ids = (new DashboardSections($this->user))->buyNow()->pluck('id');

        $this->assertTrue($ids->contains($good->id));
        $this->assertCount(1, $ids);
    }

    public function test_buy_now_savings_compare_unit_prices_for_multi_packs(): void
    {
        // A 10-pack at $60 then $50: $6 then $5 per unit, so the saving is $0.50.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/pack', [60, 50], priceFactor: 10)
            ->create(['user_id' => $this->user->id, 'status' => 'p']);
        $this->setDealScore($product, ['score' => 9.0, 'verdictKey' => 'great']);

        $summary = (new DashboardSections($this->user))->buyNowSummary();

        $this->assertSame(1, $summary['count']);
        $this->assertSame(0.5, $summary['savings']);
    }

    public function test_buy_now_pins_all_time_low_first(): void
    {
        $highScore = $this->productWithDealScore(9.0, false);
        $allTimeLow = $this->productWithDealScore(8.0, true);

        $first = (new DashboardSections($this->user))->buyNow()->first();

        $this->assertEquals($allTimeLow->id, $first->id);
    }

    public function test_buy_now_caps_to_six_highest_ranked(): void
    {
        // Seven qualifying products with distinct scores (6.1..6.7); only the
        // top six by score should survive the BUY_NOW_LIMIT cap.
        $products = collect(range(1, 7))
            ->map(fn (int $i): Product => $this->productWithDealScore(6.0 + $i * 0.1));

        $lowestScored = $products->first(); // score 6.1

        $ids = (new DashboardSections($this->user))->buyNow()->pluck('id');

        $this->assertCount(6, $ids);
        $this->assertFalse($ids->contains($lowestScored->id));
        $products->skip(1)->each(fn (Product $p) => $this->assertTrue($ids->contains($p->id)));
    }

    /**
     * Build a product with a single URL and a real, dated price history via
     * `addUrlWithPrices()` (backdates each price by day index, so the last
     * price in `$prices` becomes `current_price`).
     */
    private function productWithPrices(array $prices, array $attrs = []): Product
    {
        return Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), $prices)
            ->create(array_merge([
                'user_id' => $this->user->id,
                'status' => 'p',
            ], $attrs));
    }

    public function test_stat_bar_tracked_counts_only_products_with_price_and_cache(): void
    {
        // Real, trackable product: current_price > 0 and non-empty price_cache.
        $tracked = $this->productWithPrices([60, 60, 30]);

        // current_price is 0 -- excluded from "tracked".
        $zeroPrice = Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 0,
            'price_cache' => [['price' => 0, 'history' => []]],
        ]);

        // price_cache is empty -- excluded from "tracked".
        $emptyCache = Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 50,
            'price_cache' => [],
        ]);

        $this->assertSame(0.0, (float) $zeroPrice->fresh()->current_price);
        $this->assertSame([], $emptyCache->fresh()->price_cache);

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame(1, $stats['tracked']);
    }

    public function test_stat_bar_potential_savings_sums_positive_drops_and_clamps_at_zero(): void
    {
        // avg = (60+50+30+40)/4 = 45, current (last price) = 40 -> savings = 5.
        $this->productWithPrices([60, 50, 30, 40]);

        // avg = (60+60+70)/3 = 63.33, current (last price) = 70 -> above average,
        // savings clamps to 0 rather than going negative.
        $this->productWithPrices([60, 60, 70]);

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame('$5.00', $stats['potentialSavings']);
    }

    public function test_stat_bar_at_lowest_and_below_average_counts(): void
    {
        // current (30) <= min (30) -> Trend::Lowest.
        $lowest = $this->productWithPrices([60, 60, 30]);

        // current (40) < avg (45), > min (30) -> Trend::Down.
        $down = $this->productWithPrices([60, 50, 30, 40]);

        // current (70) > avg (63.33) -> Trend::Up, excluded from both counts.
        $this->productWithPrices([60, 60, 70]);

        // current (60) == avg (60) -> Trend::None, excluded from both counts.
        $this->productWithPrices([60, 59, 61, 60]);

        $this->assertSame('lowest', $lowest->fresh()->trend);
        $this->assertSame('down', $down->fresh()->trend);

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame(1, $stats['atLowest']);
        $this->assertSame(2, $stats['belowAverage']);
    }

    public function test_stat_bar_out_of_stock_counts_products_whose_price_cache_has_an_out_of_stock_row(): void
    {
        // One in-stock URL (keeps current_price > 0 / product tracked) plus one
        // out-of-stock URL, so price_cache carries an out-of-stock row without
        // zeroing current_price (mirrors ProductTest's multi-url convention).
        $product = $this->productWithPrices([60, 60, 70]);

        Url::factory()->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example.com/oos',
            'availability' => StockStatus::OutOfStock,
        ]);

        $product->updatePriceCache();

        $this->assertGreaterThan(0, $product->fresh()->current_price);
        $this->assertTrue(collect($product->fresh()->price_cache)->contains(
            fn (array $row): bool => ($row['availability'] ?? null) === StockStatus::OutOfStock->value
        ));

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame(1, $stats['outOfStock']);
    }

    public function test_stat_bar_out_of_stock_counts_products_without_a_current_price(): void
    {
        // A product whose only URL is out of stock has no current price, so it is
        // not tracked, but it still has to show up in the out-of-stock count.
        Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'current_price' => 0,
            'price_cache' => [['price' => null, 'availability' => StockStatus::OutOfStock->value, 'history' => []]],
        ]);

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame(0, $stats['tracked']);
        $this->assertSame(1, $stats['outOfStock']);
    }

    public function test_stat_bar_out_of_stock_ignores_products_that_are_not_favourites(): void
    {
        // The dashboard shows favourites only, so the tile counts favourites only.
        Product::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'p',
            'favourite' => false,
            'current_price' => 0,
            'price_cache' => [['price' => null, 'availability' => StockStatus::OutOfStock->value, 'history' => []]],
        ]);

        $stats = (new DashboardSections($this->user))->statBar();

        $this->assertSame(0, $stats['outOfStock']);
    }

    public function test_recently_dropped_includes_products_with_a_recent_drop_and_excludes_others(): void
    {
        // Strictly decreasing: every earlier (backdated) price is greater than
        // the current (latest) price -- matches scopeLowestPriceInDays(7).
        $dropped = $this->productWithPrices([50, 40, 30]);

        // Strictly increasing: no earlier price exceeds the current price --
        // no drop recorded in the window.
        $notDropped = $this->productWithPrices([30, 40, 50]);

        $ids = (new DashboardSections($this->user))->recentlyDropped()->pluck('id');

        $this->assertTrue($ids->contains($dropped->id));
        $this->assertFalse($ids->contains($notDropped->id));
    }

    public function test_recently_dropped_sorts_by_drop_magnitude_descending(): void
    {
        // avg = 70, current = 40 -> drop magnitude 30.
        $biggerDrop = $this->productWithPrices([100, 40]);

        // avg = 55, current = 50 -> drop magnitude 5.
        $smallerDrop = $this->productWithPrices([60, 50]);

        $ids = (new DashboardSections($this->user))->recentlyDropped()->pluck('id')->values();

        $this->assertSame([$biggerDrop->id, $smallerDrop->id], $ids->all());
    }

    public function test_recently_dropped_caps_to_six_highest_ranked(): void
    {
        // Seven qualifying products with distinct drop magnitudes (10..70 in
        // steps of 10); only the top six by drop size should survive the
        // RECENTLY_DROPPED_LIMIT cap.
        $products = collect(range(1, 7))
            ->map(fn (int $i): Product => $this->productWithPrices([100 + $i * 20, 100]));

        $smallestDrop = $products->first(); // drop magnitude 10

        $ids = (new DashboardSections($this->user))->recentlyDropped()->pluck('id');

        $this->assertCount(6, $ids);
        $this->assertFalse($ids->contains($smallestDrop->id));
        $products->skip(1)->each(fn (Product $p) => $this->assertTrue($ids->contains($p->id)));
    }

    public function test_recently_dropped_excludes_zero_price_products_despite_a_recorded_drop(): void
    {
        // Real price history that satisfies scopeLowestPriceInDays(7) (0 < every
        // historical row once current_price is forced to 0 below), but the
        // product is excluded via the shared `isTracked()` guard.
        $product = $this->productWithPrices([50, 40, 30]);
        $product->forceFill(['current_price' => 0])->saveQuietly();

        $this->assertSame(0.0, (float) $product->fresh()->current_price);

        $ids = (new DashboardSections($this->user))->recentlyDropped()->pluck('id');

        $this->assertFalse($ids->contains($product->id));
    }

    public function test_failed_listing_count_counts_stale_listings_of_active_products(): void
    {
        $stale = Product::factory()
            ->addUrlWithPrices('https://example.com/failed-a', [100.0])
            ->addUrlWithPrices('https://example.org/failed-b', [90.0])
            ->create(['user_id' => $this->user->id, 'status' => 'p', 'paused' => false]);

        $cache = $stale->price_cache;
        $cache[0]['last_scrape'] = now()->subDays(2)->toDateTimeString();
        $cache[1]['last_scrape'] = now()->subDays(3)->toDateTimeString();
        $stale->forceFill(['price_cache' => $cache])->saveQuietly();

        $paused = Product::factory()
            ->addUrlWithPrices('https://example.net/paused', [100.0])
            ->create(['user_id' => $this->user->id, 'status' => 'p', 'paused' => true]);

        $pausedCache = $paused->price_cache;
        $pausedCache[0]['last_scrape'] = now()->subDays(2)->toDateTimeString();
        $paused->forceFill(['price_cache' => $pausedCache])->saveQuietly();

        $fresh = Product::factory()
            ->addUrlWithPrices('https://example.com/fresh', [100.0])
            ->create(['user_id' => $this->user->id, 'status' => 'p', 'paused' => false]);

        // The factory dates prices at 06:00 yesterday, which is only fresh before 06:00 today.
        $freshCache = $fresh->price_cache;
        $freshCache[0]['last_scrape'] = now()->subHour()->toDateTimeString();
        $fresh->forceFill(['price_cache' => $freshCache])->saveQuietly();

        $this->assertSame(2, (new DashboardSections($this->user))->failedListingCount());
    }

    /**
     * A listing whose first check failed has no price, so it has no price
     * cache row. The attention panel still lists and counts it.
     */
    public function test_a_listing_without_any_price_needs_attention(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/fine', [100.0])
            ->create(['user_id' => $this->user->id, 'status' => 'p', 'paused' => false, 'title' => 'Kettle']);
        $cache = $product->price_cache;
        $cache[0]['last_scrape'] = now()->subHour()->toDateTimeString();
        $product->forceFill(['price_cache' => $cache])->saveQuietly();
        Url::factory()->for($product)->create(['url' => 'https://example.org/never']);

        $sections = new DashboardSections($this->user);
        $rows = $sections->failedListings();

        $this->assertSame(1, $sections->failedListingCount());
        $this->assertCount(1, $rows);
        $this->assertSame('Kettle', $rows[0]['title']);
        $this->assertSame('no price found yet', $rows[0]['detail']);
    }

    /**
     * Without currency conversion, savings in two currencies cannot be added,
     * so the summary has no total.
     */
    public function test_buy_now_savings_are_not_added_across_currencies(): void
    {
        $usd = Product::factory()
            ->addUrlWithPrices('https://example.com/usd', [60, 50])
            ->create(['user_id' => $this->user->id, 'status' => 'p']);
        $jpy = Product::factory()
            ->addUrlWithPrices('https://example.jp/jpy', [6000, 5000])
            ->create(['user_id' => $this->user->id, 'status' => 'p']);
        /** @var Store $store */
        $store = $jpy->urls()->firstOrFail()->store;
        $store->update(['settings' => ['locale_settings' => ['locale' => 'ja_JP', 'currency' => 'JPY']]]);
        $jpy->updatePriceCache();
        $this->setDealScore($usd, ['score' => 9.0, 'verdictKey' => 'great']);
        $this->setDealScore($jpy->fresh(), ['score' => 9.0, 'verdictKey' => 'great']);

        $summary = (new DashboardSections($this->user))->buyNowSummary();

        $this->assertSame(2, $summary['count']);
        $this->assertSame(0.0, $summary['savings']);
    }
}
