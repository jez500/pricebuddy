<?php

namespace Tests\Feature\Insights;

use App\Dto\Insights\ProductInsightsData;
use App\Dto\ProductCardDto;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Insights\ProductInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\ScraperTrait;

class InsightsCacheTest extends TestCase
{
    use RefreshDatabase;
    use ScraperTrait;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Store::query()->delete();
        Store::factory()->create(['domains' => [['domain' => 'example.com']]]);
    }

    private function productWithPrices(): Product
    {
        return Product::factory()
            ->addUrlWithPrices('https://example.com/p1', [120, 110, 100, 95])
            ->create(['user_id' => $this->user->id]);
    }

    public function test_update_insights_cache_populates_column(): void
    {
        $product = $this->productWithPrices();
        $product->update(['insights_cache' => null]);

        $product->updateInsightsCache();

        $product->refresh();
        $this->assertIsArray($product->insights_cache);
        $this->assertArrayHasKey('dealScore', $product->insights_cache);
        $this->assertArrayHasKey('stats', $product->insights_cache);
    }

    public function test_update_price_cache_leaves_insights_cache_untouched(): void
    {
        // Decoupling guard: rebuilding price_cache must NOT recompute the heavy
        // insights cache (that now happens only at the end of a full cycle).
        $product = $this->productWithPrices()->fresh();
        $product->update(['insights_cache' => ['sentinel' => true]]);

        $product->updatePriceCache();

        $product->refresh();
        $this->assertSame(['sentinel' => true], $product->insights_cache);
    }

    public function test_for_reads_from_cache_column(): void
    {
        $product = $this->productWithPrices()->fresh();

        $cache = $product->insights_cache;
        $cache['bestStore'] = 'SENTINEL STORE';
        $product->update(['insights_cache' => $cache]);

        $insights = ProductInsights::for($product->fresh());

        $this->assertSame('SENTINEL STORE', $insights->bestStore);
    }

    public function test_for_computes_live_when_cache_null(): void
    {
        $product = $this->productWithPrices();
        $product->update(['insights_cache' => null]);

        $insights = ProductInsights::for($product->fresh());

        $this->assertInstanceOf(ProductInsightsData::class, $insights);
        $this->assertTrue($insights->hasEnoughData);
    }

    public function test_build_matches_rehydrated_cache(): void
    {
        $product = $this->productWithPrices()->fresh();

        $live = ProductInsights::build($product)->toArray();
        $cached = ProductInsights::for($product)->toArray();

        $this->assertEquals($live, $cached);
    }

    /**
     * The 12-month low, high and average leave out prices outside the product's price range.
     */
    public function test_the_stats_leave_out_prices_outside_the_price_range(): void
    {
        $prices = array_fill(0, 30, 100.0);
        $prices[5] = 20.0;
        $prices[15] = 500.0;
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => User::factory()->create()->id]);

        $stats = ProductInsights::build($product->fresh())->stats;
        $this->assertSame(20.0, $stats->lowest);
        $this->assertSame(500.0, $stats->highest);

        $product->forceFill(['ignore_price_below' => 50, 'ignore_price_above' => 200])->saveQuietly();
        $stats = ProductInsights::build($product->fresh())->stats;

        $this->assertSame(100.0, $stats->lowest);
        $this->assertSame(100.0, $stats->highest);
        $this->assertSame(100.0, $stats->average);
        // The meter still counts both days as unusual, so the history link finds them.
        $this->assertSame(2, ProductCardDto::fromProduct($product->fresh())->outlierCount);
    }
}
