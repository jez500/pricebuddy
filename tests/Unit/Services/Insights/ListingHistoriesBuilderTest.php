<?php

namespace Tests\Unit\Services\Insights;

use App\Models\Product;
use App\Services\Insights\ListingHistoriesBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingHistoriesBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_one_listing_per_url_with_store_name_and_history(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [50, 45, 42])
            ->addUrlWithPrices('https://example-b.com/p', [60, 55])
            ->create();

        $listings = (new ListingHistoriesBuilder)->build($product);

        $this->assertCount(2, $listings);
        $this->assertSame(3, $listings->firstWhere('storeName', $product->urls[0]->store->name)->history->count());
        $this->assertSame(42.0, (float) $listings->firstWhere('storeName', $product->urls[0]->store->name)->history->last());
    }

    /**
     * Insights compare listings per unit, so a 10-pack at $50 and a single at $6
     * compare as $5 and $6. The card shows the unit price, so the numbers agree.
     */
    public function test_it_uses_unit_prices_so_pack_sizes_compare_fairly(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 50], priceFactor: 10)
            ->addUrlWithPrices('https://example-b.com/p', [6, 6])
            ->create();

        $listings = (new ListingHistoriesBuilder)->build($product);

        $this->assertSame(5.0, (float) $listings->firstWhere('storeName', $product->urls[0]->store->name)->history->last());
        $this->assertSame(6.0, (float) $listings->firstWhere('storeName', $product->urls[1]->store->name)->history->last());
    }
}
