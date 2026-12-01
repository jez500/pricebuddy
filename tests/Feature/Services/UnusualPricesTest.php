<?php

namespace Tests\Feature\Services;

use App\Models\Price;
use App\Models\Product;
use App\Models\User;
use App\Services\Insights\UnusualPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The price records behind the days that the meter leaves out.
 */
class UnusualPricesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, float>  $prices
     */
    private function product(array $prices): Product
    {
        return Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => User::factory()->create()->id])
            ->fresh();
    }

    public function test_it_finds_the_record_of_an_unusual_low_day(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = $this->product($prices);

        $ids = UnusualPrices::for($product)->priceIds();

        $this->assertCount(1, $ids);
        $this->assertSame(40.0, (float) Price::query()->findOrFail($ids[0])->price);
        $this->assertTrue(UnusualPrices::for($product)->exists());
    }

    public function test_a_usual_history_has_no_unusual_records(): void
    {
        $product = $this->product(array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30)));

        $this->assertSame([], UnusualPrices::for($product)->priceIds());
        $this->assertFalse(UnusualPrices::for($product)->exists());
    }

    /**
     * Another store's normal price on the same day is not unusual.
     */
    public function test_only_the_unusual_listing_of_the_day_is_found(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->addUrlWithPrices('https://other.example.com/item', array_fill(0, 31, 110.0))
            ->create(['user_id' => User::factory()->create()->id])
            ->fresh();

        $ids = UnusualPrices::for($product)->priceIds();

        $this->assertCount(1, $ids);
        $this->assertSame(40.0, (float) Price::query()->findOrFail($ids[0])->price);
    }

    /**
     * Today's price can be unusual too. The meter keeps today's price in its
     * range, but the history still finds the record.
     */
    public function test_it_finds_an_unusual_price_today(): void
    {
        $prices = array_merge(array_fill(0, 30, 100.0), [20.0]);
        $product = $this->product($prices);

        $ids = UnusualPrices::for($product)->priceIds();

        $this->assertCount(1, $ids);
        $this->assertSame(20.0, (float) Price::query()->findOrFail($ids[0])->price);
        $this->assertTrue(UnusualPrices::for($product)->exists());
    }

    /**
     * Under "Ignore if under", a price is unusual. Above it, the price is real.
     */
    public function test_the_floor_decides_which_records_are_unusual(): void
    {
        $prices = array_merge(array_fill(0, 30, 100.0), [60.0, 20.0], array_fill(0, 5, 100.0));
        $product = $this->product($prices);
        $product->forceFill(['ignore_price_below' => 50])->saveQuietly();
        $product = $product->fresh();

        $ids = UnusualPrices::for($product)->priceIds();

        $this->assertCount(1, $ids);
        $this->assertSame(20.0, (float) Price::query()->findOrFail($ids[0])->price);
    }
}
