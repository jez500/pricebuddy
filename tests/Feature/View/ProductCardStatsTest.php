<?php

namespace Tests\Feature\View;

use App\Dto\ProductCardDto;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\User;
use App\Services\Insights\ProductInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The card numbers (low, average, high and the distance from the average) come
 * from the same daily best unit price that the Insights tab and the verdict use.
 */
class ProductCardStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_the_average_is_the_average_of_the_daily_best_price(): void
    {
        // Daily best is [100, 80]. A pooled average of every listing would be 145.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [100, 80])
            ->addUrlWithPrices('https://example.org/b', [200, 200])
            ->create(['user_id' => auth()->id()])
            ->fresh();

        $card = ProductCardDto::fromProduct($product);

        $this->assertSame('$90.00', $card->avg);
        $this->assertSame('$80.00', $card->low);
        $this->assertSame('$100.00', $card->high);
        $this->assertSame('−11%', $card->deltaPercent);
    }

    public function test_the_card_compares_unit_prices(): void
    {
        // A 10-pack at $60 then $50 is $6 then $5 per unit.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [60, 50], priceFactor: 10)
            ->create(['user_id' => auth()->id()])
            ->fresh();

        $card = ProductCardDto::fromProduct($product);

        $this->assertSame('$5.50', $card->avg);
        $this->assertSame('$5.00', $card->low);
        $this->assertSame('−9%', $card->deltaPercent);
    }

    public function test_the_range_is_hidden_when_listings_use_different_currencies(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [100, 80])
            ->addUrlWithPrices('https://example.org/b', [200, 200])
            ->create(['user_id' => auth()->id()]);

        $store = $product->urls[1]->store;
        $store->update(['settings' => array_merge($store->settings ?? [], ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']])]);
        $product->updatePriceCache();
        $product->updateInsightsCache();

        $card = ProductCardDto::fromProduct($product->fresh());

        $this->assertNull($card->avg);
        $this->assertNull($card->low);
        $this->assertNull($card->high);
        $this->assertNull($card->deltaPercent);
        $this->assertNull($card->deltaText);
        $this->assertNull($card->verdict);
        $this->assertSame('unknown', $card->verdictTone);
        $this->assertFalse($card->isGoodToBuy);
    }

    public function test_store_count_counts_distinct_stores_and_listing_count_counts_urls(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [20])
            ->addUrlWithPrices('https://example.com/b', [25])
            ->addUrlWithPrices('https://example.org/c', [30])
            ->create(['user_id' => auth()->id()])
            ->fresh();

        $card = ProductCardDto::fromProduct($product);

        $this->assertSame(2, $card->storeCount);
        $this->assertSame(3, $card->listingCount);
    }

    public function test_insights_today_is_the_in_stock_price_the_card_shows(): void
    {
        // An out-of-stock store still shows $50. The cheapest store with stock is at $70.
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/gone', [60, 50], availability: StockStatus::OutOfStock)
            ->addUrlWithPrices('https://example.org/here', [80, 70])
            ->create(['user_id' => auth()->id()])
            ->fresh();

        $insights = ProductInsights::build($product);
        $card = ProductCardDto::fromProduct($product);

        $this->assertSame(70.0, $insights->bestPrice);
        $this->assertSame(70.0, $insights->stats->current);
        $this->assertSame(70.0, $card->latestPrice->getUnitPrice());
    }
}
