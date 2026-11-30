<?php

namespace Tests\Feature\View;

use App\Dto\ProductPageDto;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\User;
use App\Services\Insights\ProductInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A price alert compares the target with the price the store charges (the pack
 * price). Every screen that shows the target must use that same price, or the
 * screen can say the target is reached when no alert is sent.
 */
class TargetPriceBasisTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());

        // A 10-pack at $80 then $75 ($7.50 per unit). The target is $70.
        $this->product = Product::factory()
            ->addUrlWithPrices('https://example.com/pack', [80, 75], priceFactor: 10)
            ->create(['user_id' => auth()->id(), 'notify_price' => 70, 'notify_percent' => null])
            ->fresh();
    }

    public function test_the_overview_target_uses_the_pack_price(): void
    {
        $target = ProductPageDto::fromProduct($this->product)->target;

        $this->assertNotNull($target);
        $this->assertFalse($target['reached']);
        $this->assertSame('$5.00 away', $target['note']);
        $this->assertNull($target['position']);
    }

    public function test_the_insights_target_tracker_uses_the_pack_price(): void
    {
        $tracker = ProductInsights::build($this->product)->targetTracker;

        $this->assertNotNull($tracker);
        $this->assertSame(75.0, $tracker->current);
        $this->assertSame(5.0, $tracker->gap);
        $this->assertSame(0, $tracker->hitCount);
    }

    public function test_the_card_does_not_claim_the_target_is_hit(): void
    {
        $this->assertFalse($this->product->is_notified_price);
    }

    public function test_the_target_marker_shows_for_a_single_item(): void
    {
        $single = Product::factory()
            ->addUrlWithPrices('https://example.org/single', [80, 60, 75])
            ->create(['user_id' => auth()->id(), 'notify_price' => 70, 'notify_percent' => null])
            ->fresh();

        $target = ProductPageDto::fromProduct($single)->target;

        $this->assertSame('$5.00 away', $target['note']);
        $this->assertSame(50.0, $target['position']);
    }

    public function test_every_target_screen_uses_the_lowest_in_stock_pack_price(): void
    {
        // The 10-pack is cheapest per unit ($7). The 7-pack ($52, $7.43 per
        // unit) is under the $65 target, so the alert fires on the 7-pack.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/ten', [72, 70], priceFactor: 10)
            ->addUrlWithPrices('https://example.org/seven', [55, 52], priceFactor: 7)
            ->create(['user_id' => auth()->id(), 'notify_price' => 65, 'notify_percent' => null])
            ->fresh();

        $this->assertSame(10.0, $product->getPriceCache()->first()->getPriceFactor());
        $this->assertTrue($product->is_notified_price);

        $target = ProductPageDto::fromProduct($product)->target;
        $this->assertTrue($target['reached']);
        $seven = $product->cheapestInStockListing();
        $this->assertSame('Reached at '.$seven->getStoreName().' ($52.00 pack)', $target['note']);
        $this->assertNull($target['position']);

        $tracker = ProductInsights::build($product)->targetTracker;
        $this->assertSame(52.0, $tracker->current);
    }

    public function test_the_tracker_counts_hits_when_pack_sizes_differ_a_lot(): void
    {
        // A single bottle next to a 24-pack. The pack prices are far apart, but
        // both are real. The alert fired at $6.50, so the tracker must count it.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/single', [8, 6.5, 8, 8])
            ->addUrlWithPrices('https://example.org/case', [200, 200, 200, 200], priceFactor: 24)
            ->create(['user_id' => auth()->id(), 'notify_price' => 7, 'notify_percent' => null])
            ->fresh();

        $tracker = ProductInsights::build($product)->targetTracker;

        $this->assertSame(1, $tracker->hitCount);
        $this->assertNotNull($tracker->lastHitDate);
    }

    public function test_the_tracker_has_no_current_price_when_nothing_is_in_stock(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/gone', [80, 60], availability: StockStatus::OutOfStock)
            ->create(['user_id' => auth()->id(), 'notify_price' => 70, 'notify_percent' => null])
            ->fresh();

        $tracker = ProductInsights::build($product)->targetTracker;

        $this->assertSame(0.0, $tracker->current);
        $this->assertSame(0, $tracker->progressPercent);
        $this->assertSame(1, $tracker->hitCount);
        $this->assertSame('No listing in stock', ProductPageDto::fromProduct($product)->target['note']);
    }
}
