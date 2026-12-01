<?php

namespace Tests\Feature\View;

use App\Dto\ProductPageDto;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Insights\ProductInsights;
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

    public function test_the_12_month_low_names_the_store_and_the_date(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [15, 12])
            ->addUrlWithPrices('https://example.org/b', [9, 13])
            ->create(['user_id' => auth()->id()])
            ->fresh();

        $lowest = ProductPageDto::fromProduct($product)->lowestEver;

        $this->assertSame(9.0, $lowest['price']);
        $this->assertSame($product->urls[1]->store->name, $lowest['store']);
        $this->assertSame(now()->subDays(2)->toDateString(), $lowest['date']);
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

        $insights = ProductInsights::build($product)->toArray();
        $dealScore = ['score' => 7.0, 'isAllTimeLow' => false, 'lowConfidence' => false];

        $product->forceFill(['insights_cache' => array_merge($insights, ['dealScore' => $dealScore + ['verdictKey' => 'good', 'verdict' => 'Good price']])]);
        $this->assertSame('Buy now at Alpha', ProductPageDto::fromProduct($product)->headline);

        $product->forceFill(['insights_cache' => array_merge($insights, ['dealScore' => $dealScore + ['verdictKey' => 'wait', 'verdict' => 'Wait']])]);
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

    /**
     * The meter leaves out an unusual day. The target marker uses the same
     * range as the meter, so it sits where the meter shows its price.
     */
    public function test_the_target_marker_uses_the_meter_range(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $prices = [];
        for ($day = 0; $day < 30; $day++) {
            $prices[] = $day % 2 === 0 ? 100.0 : 120.0;
        }
        $prices[10] = 20.0;
        $prices[] = 110.0;
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => $user->id, 'notify_price' => 110]);

        $page = ProductPageDto::fromProduct($product->fresh());

        $this->assertSame(100.0, $page->card->rangeLow);
        $this->assertSame(50.0, $page->target['position']);
    }

    /**
     * "Ignore if under" decides which low prices are real, so a low day above
     * it counts as the 12-month low.
     */
    public function test_the_alert_context_low_uses_the_price_range(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $prices = array_fill(0, 30, 100.0);
        $prices[10] = 20.0;
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => $user->id]);

        $this->assertStringContainsString('12-month low: $100.00', (string) ProductPageDto::alertPriceContext($product->fresh()));

        $product->update(['ignore_price_below' => 10]);

        $this->assertStringContainsString('12-month low: $20.00', (string) ProductPageDto::alertPriceContext($product->fresh()));
    }

    /**
     * Without currency conversion, a 12-month low from listings in two
     * currencies has no single currency, so the Alerts tab leaves it out.
     */
    public function test_the_alert_context_leaves_out_the_low_for_mixed_currencies(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [50, 100])
            ->addUrlWithPrices('https://example.de/item', [90, 90])
            ->create();
        /** @var Store $store */
        $store = $product->urls()->where('url', 'like', '%example.de%')->firstOrFail()->store;
        $store->update(['settings' => ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]]);
        $product->updatePriceCache();

        $context = (string) ProductPageDto::alertPriceContext($product->fresh());

        $this->assertStringContainsString('Cheapest in stock today', $context);
        $this->assertStringNotContainsString('12-month low', $context);
    }
}
