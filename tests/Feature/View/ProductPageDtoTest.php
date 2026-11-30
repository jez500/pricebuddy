<?php

namespace Tests\Feature\View;

use App\Dto\PriceCacheDto;
use App\Dto\ProductPageDto;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPageDtoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, float>  $history
     * @return array<string, mixed>
     */
    private function cacheRow(string $store, int $urlId, float $price, array $history, ?string $availability = null, ?string $lastScrape = null): array
    {
        return [
            'store_id' => $urlId,
            'store_name' => $store,
            'url_id' => $urlId,
            'url' => 'https://'.strtolower($store).'.test/item',
            'price' => $price,
            'unit_price' => $price,
            'history' => $history,
            'last_scrape' => $lastScrape ?? now()->toDateTimeString(),
            'locale' => 'en',
            'currency' => 'USD',
            'availability' => $availability,
        ];
    }

    private function product(array $priceCache, array $attributes = []): Product
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return Product::factory()->create(array_merge([
            'user_id' => $user->id,
            'current_price' => $priceCache[0]['price'] ?? 0,
            'price_cache' => $priceCache,
        ], $attributes));
    }

    public function test_percent_of_days_above_today(): void
    {
        // 12, 14 and 16 are above 11: 3 of 5 days.
        $this->assertSame(60, ProductPageDto::percentOfDaysAbove([10, 12, 14, 16, 8], 11));
        $this->assertNull(ProductPageDto::percentOfDaysAbove([10], 11));
    }

    public function test_lowest_ever_names_the_store_and_the_date(): void
    {
        $prices = collect([
            PriceCacheDto::fromArray($this->cacheRow('Alpha', 1, 12, ['2026-10-01' => 15, '2026-10-02' => 12])),
            PriceCacheDto::fromArray($this->cacheRow('Beta', 2, 13, ['2026-09-10' => 9, '2026-10-02' => 13])),
        ]);

        $this->assertSame(['price' => 9.0, 'store' => 'Beta', 'date' => '2026-09-10'], ProductPageDto::lowestEver($prices));
    }

    public function test_listings_split_in_stock_and_out_of_stock(): void
    {
        $product = $this->product([
            $this->cacheRow('Alpha', 1, 12, [now()->subDays(40)->toDateString() => 15, now()->toDateString() => 12]),
            $this->cacheRow('Beta', 2, 9, [now()->toDateString() => 9], StockStatus::OutOfStock->value),
        ]);

        $page = ProductPageDto::fromProduct($product);

        $this->assertCount(1, $page->inStock);
        $this->assertSame('Alpha', $page->inStock[0]['store']);
        $this->assertSame('−20%', $page->inStock[0]['delta30']);
        $this->assertSame('good', $page->inStock[0]['delta30Tone']);
        $this->assertCount(1, $page->outOfStock);
        $this->assertSame('Beta', $page->outOfStock[0]['store']);
    }

    public function test_a_listing_checked_over_a_day_ago_is_stale(): void
    {
        $product = $this->product([
            $this->cacheRow('Alpha', 1, 12, [now()->toDateString() => 12], lastScrape: now()->subDays(3)->toDateTimeString()),
        ]);

        $this->assertTrue(ProductPageDto::fromProduct($product)->inStock[0]['stale']);
    }

    public function test_headline_follows_the_verdict(): void
    {
        $product = $this->product([$this->cacheRow('Alpha', 1, 12, [now()->toDateString() => 12])]);

        $product->forceFill(['insights_cache' => ['dealScore' => ['verdictKey' => 'good', 'verdict' => 'Good price', 'lowConfidence' => false]]]);
        $this->assertSame('Buy now at Alpha', ProductPageDto::fromProduct($product)->headline);

        $product->forceFill(['insights_cache' => ['dealScore' => ['verdictKey' => 'wait', 'verdict' => 'Wait', 'lowConfidence' => false]]]);
        $this->assertSame('Consider waiting', ProductPageDto::fromProduct($product)->headline);
    }

    public function test_target_shows_the_distance_to_the_alert_price(): void
    {
        $product = $this->product(
            [$this->cacheRow('Alpha', 1, 12, [now()->subDay()->toDateString() => 20, now()->toDateString() => 12])],
            ['notify_price' => 10],
        );

        $target = ProductPageDto::fromProduct($product)->target;

        $this->assertNotNull($target);
        $this->assertSame('$10.00', $target['price']);
        $this->assertSame('$2.00 away', $target['note']);
    }

    /**
     * A listing that moved to a store in another currency keeps its old
     * prices. Without conversion they are in another currency, so the
     * history leaves them out and the 12-month low does not use them.
     */
    public function test_prices_from_a_former_store_in_another_currency_are_left_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/moved', [5, 50, 60, 55])
            ->create(['user_id' => $user->id]);
        $url = $product->urls()->firstOrFail();
        $url->store->update(['settings' => ['locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']]]);
        $eurStore = Store::factory()->create(['settings' => ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]]);
        $url->prices()->where('price', 5)->update(['store_id' => $eurStore->id]);
        $product->updatePriceCache();
        $product->updateInsightsCache();
        $product = $product->fresh();

        $this->assertNotContains(5.0, $product->getPriceHistory(convert: false)->get($url->id)->map(fn ($price): float => (float) $price)->all());
        $this->assertSame('$50.00', ProductPageDto::fromProduct($product)->lowestEverPrice);
    }
}
