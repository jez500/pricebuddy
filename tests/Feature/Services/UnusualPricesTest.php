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
}
