<?php

namespace Tests\Feature\View;

use App\Dto\ProductCardDto;
use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\User;
use App\Services\Insights\ProductInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\DealScoreTrait;

/**
 * The dashboard product card: the summary line under the price, and the
 * sparkline in the footer.
 */
class ProductCardSummaryTest extends TestCase
{
    use DealScoreTrait, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function productWithPrices(array $prices): Product
    {
        return Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => auth()->id()])
            ->fresh();
    }

    public function test_the_delta_sits_under_the_price_and_the_reason_sits_in_the_footer(): void
    {
        $product = $this->productWithPrices([10.0, 20.0, 30.0, 60.0]);
        $card = ProductCardDto::fromProduct($product);

        $this->assertNotNull($card->verdictReason);
        $this->assertNotNull($card->deltaText);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSeeInOrder([
                'pb-card__price-row',
                'pb-card__pack pb-card__delta-line',
                $card->deltaText,
                'pb-meter',
                'pb-card__foot',
                'pb-card__summary',
                $card->verdictReason,
            ], false)
            ->assertDontSee('pb-meter__summary', false);
    }

    /**
     * The verdict sets the colour of the card. The text that compares the price
     * with the average is a fact, not a judgement, so it stays neutral.
     */
    public function test_the_summary_and_the_delta_stay_neutral(): void
    {
        $dear = $this->productWithPrices([10.0, 20.0, 30.0, 60.0]);
        $cheap = $this->productWithPrices([60.0, 50.0, 40.0, 10.0]);

        foreach ([$dear, $cheap] as $product) {
            $this->blade('<x-product-card :product="$product" />', ['product' => $product])
                ->assertSee('pb-card__summary pb-tone-flat', false)
                ->assertSee('pb-card__delta-line pb-tone-flat', false)
                ->assertDontSee('pb-tone-good', false)
                ->assertDontSee('pb-tone-bad', false);
        }
    }

    public function test_the_summary_is_neutral_at_the_average_price(): void
    {
        $product = $this->productWithPrices([20.0, 20.0, 20.0]);

        $this->assertSame('flat', ProductCardDto::fromProduct($product)->priceTone);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSee('pb-card__summary pb-tone-flat', false);
    }

    /**
     * The meter dot matches the verdict pill, even when the price is on the
     * other side of the average.
     */
    public function test_the_meter_dot_takes_the_verdict_colour(): void
    {
        $cheapButWait = $this->setDealScore($this->productWithPrices([60.0, 50.0, 40.0, 10.0]), ['verdictKey' => 'wait']);
        $dearButGreat = $this->setDealScore($this->productWithPrices([10.0, 20.0, 30.0, 60.0]), ['verdictKey' => 'great']);
        $fair = $this->setDealScore($this->productWithPrices([60.0, 50.0, 40.0, 10.0]), ['verdictKey' => 'average']);
        $tooEarly = $this->setDealScore($this->productWithPrices([60.0, 50.0, 40.0, 10.0]), ['verdictKey' => 'great', 'lowConfidence' => true]);

        $this->assertSame('bad', ProductCardDto::fromProduct($cheapButWait)->verdictColour);
        $this->assertSame('good', ProductCardDto::fromProduct($dearButGreat)->verdictColour);

        $this->blade('<x-product-card :product="$product" />', ['product' => $cheapButWait])
            ->assertSee('pb-meter__dot pb-meter__dot--bad', false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $dearButGreat])
            ->assertSee('pb-meter__dot pb-meter__dot--good', false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $fair])
            ->assertSee('pb-meter__dot pb-meter__dot--flat', false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $tooEarly])
            ->assertSee('pb-meter__dot pb-meter__dot--flat', false);
    }

    public function test_the_delta_compares_with_the_average(): void
    {
        $dear = ProductCardDto::fromProduct($this->productWithPrices([10.0, 20.0, 30.0, 60.0]));
        $cheap = ProductCardDto::fromProduct($this->productWithPrices([60.0, 50.0, 40.0, 10.0]));
        $flat = ProductCardDto::fromProduct($this->productWithPrices([20.0, 20.0, 20.0]));

        $this->assertStringEndsWith('above average', (string) $dear->deltaText);
        $this->assertStringEndsWith('below average', (string) $cheap->deltaText);
        $this->assertSame('At its average price', $flat->deltaText);
    }

    /**
     * Buy is filled in the brand colour only when the card is good to buy.
     */
    public function test_buy_is_the_primary_action_only_when_good_to_buy(): void
    {
        $great = $this->setDealScore($this->productWithPrices([60.0, 50.0, 40.0, 10.0]), ['verdictKey' => 'great']);
        $pricey = $this->setDealScore($this->productWithPrices([10.0, 20.0, 30.0, 60.0]), ['verdictKey' => 'pricey']);

        $this->blade('<x-product-card :product="$product" />', ['product' => $great])
            ->assertSee('class="pb-btn-neutral pb-btn-buy"', false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $pricey])
            ->assertDontSee('pb-btn-buy', false);
    }

    public function test_the_footer_has_no_sparkline(): void
    {
        $product = $this->productWithPrices([10.0, 20.0, 30.0, 60.0]);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertDontSee('pb-card__spark', false);
    }

    public function test_the_listings_button_shows_the_listing_count_in_words(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [20.0])
            ->addUrlWithPrices('https://example.org/b', [25.0])
            ->create(['user_id' => auth()->id()])
            ->fresh();
        $single = $this->productWithPrices([20.0]);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSeeInOrder(['pb-card__listings', '2 listings'], false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $single])
            ->assertSeeInOrder(['pb-card__listings', '1 listing'], false);
    }

    /**
     * The footer says why the verdict is what it is, in the verdict's own terms,
     * so it never contradicts the pill.
     */
    public function test_the_footer_gives_the_reason_for_the_verdict(): void
    {
        $atLow = $this->setDealScore($this->productWithPrices([60.0, 50.0, 40.0, 10.0]), ['verdictKey' => 'great', 'isAllTimeLow' => true]);
        $good = $this->setDealScore($this->productWithPrices([10.0, 60.0, 50.0, 40.0, 30.0]), ['verdictKey' => 'good']);
        $wait = $this->setDealScore($this->productWithPrices([10.0, 20.0, 30.0, 60.0]), ['verdictKey' => 'wait']);
        $tooEarly = $this->setDealScore($this->productWithPrices([20.0, 30.0]), ['verdictKey' => 'great', 'lowConfidence' => true]);

        $this->assertSame('Lowest price on record', ProductCardDto::fromProduct($atLow)->verdictReason);
        $this->assertSame('Cheaper than 60% of recorded days', ProductCardDto::fromProduct($good)->verdictReason);
        $this->assertSame('Highest price on record', ProductCardDto::fromProduct($wait)->verdictReason);
        $this->assertSame('Cheaper than only 25% of recorded days', ProductCardDto::fromProduct($this->setDealScore($this->productWithPrices([10.0, 20.0, 60.0, 30.0]), ['verdictKey' => 'wait']))->verdictReason);
        $this->assertSame('Not enough price history yet', ProductCardDto::fromProduct($tooEarly)->verdictReason);

        $this->blade('<x-product-card :product="$product" />', ['product' => $wait])
            ->assertSeeInOrder(['pb-card__summary', 'Highest price on record'], false)
            ->assertDontSee('pb-card__summary pb-tone-flat">About average', false);
    }

    public function test_the_footer_explains_a_missing_verdict_for_mixed_currencies(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [20.0, 30.0])
            ->addUrlWithPrices('https://example.org/b', [25.0, 35.0])
            ->create(['user_id' => auth()->id()]);
        $product->urls()->first()->store->update(['settings' => array_merge((array) $product->urls()->first()->store->settings, ['locale_settings' => ['locale' => 'en_GB', 'currency' => 'GBP']])]);
        $product->updatePriceCache();
        $product = $product->fresh();

        $card = ProductCardDto::fromProduct($product);

        $this->assertNull($card->verdict);
        $this->assertSame('No verdict: mixed currencies', $card->verdictReason);
    }

    /**
     * A meter needs a range. With one price, or the same price every day, the
     * card says so in words.
     */
    public function test_the_meter_needs_a_range(): void
    {
        $flat = $this->productWithPrices([20.0, 20.0, 20.0]);
        $card = ProductCardDto::fromProduct($flat);

        $this->assertFalse($card->hasRange);

        $this->blade('<x-product-card :product="$product" />', ['product' => $flat])
            ->assertDontSee('pb-meter__dot', false)
            ->assertSee('Always '.$card->low.' so far', false)
            ->assertDontSee('pb-card__delta-line', false);
    }

    /**
     * One bad reading should not stretch the meter. Prices far from the median
     * stay out of the range, and the card says how many it left out.
     */
    public function test_the_meter_leaves_out_unusual_prices(): void
    {
        // 30 days near $100 and one bad reading of $40.
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = $this->productWithPrices($prices);
        $card = ProductCardDto::fromProduct($product);

        $this->assertSame(1, $card->outlierCount);
        $this->assertSame('$98.00', $card->low);
        $this->assertSame('$104.00', $card->high);
        $this->assertSame(40.0, ProductInsights::for($product)->stats->lowest);

        // A warning badge with the pills links to the unusual prices in the history.
        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSee('1 unusual price')
            ->assertDontSee('left out of the range')
            ->assertSee('href="'.e($product->view_url.'?tab=history&unusual=1').'" class="pb-pill pb-pill--health"', false);
    }

    /**
     * When the meter leaves out unusual prices and the rest are all the same,
     * the card does not say "Always". It says how many prices it left out.
     */
    public function test_a_flat_range_with_left_out_prices_keeps_the_note(): void
    {
        $prices = array_fill(0, 30, 100.0);
        $prices[10] = 50.0;
        $prices[] = 100.0;
        $product = $this->productWithPrices($prices);
        $card = ProductCardDto::fromProduct($product);

        $this->assertFalse($card->hasRange);
        $this->assertSame(1, $card->outlierCount);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertDontSee('Always '.$card->low.' so far', false)
            ->assertSee('Usually '.$card->low, false)
            ->assertSee('1 unusual price')
            ->assertSee('pb-pill pb-pill--health', false);
    }

    /**
     * The unusual badge comes before the alert badge. The alert badge opens the Alerts tab.
     */
    public function test_the_alert_badge_links_to_the_alerts_tab(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = $this->productWithPrices($prices);
        $product->update(['notify_price' => 50]);
        $product = $product->fresh();

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSee('href="'.e(ProductResource::getUrl('edit', ['record' => $product]).'?tab=-alerts-tab').'" class="pb-pill pb-pill--fair"', false)
            ->assertSeeInOrder(['1 unusual price', 'Alert at']);
    }

    /**
     * A hit target is more important than a set alert, so only the hit uses the alert tint.
     */
    public function test_only_a_hit_target_uses_the_alert_tint(): void
    {
        $product = $this->productWithPrices(array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30)));

        $product->update(['notify_price' => 50]);
        $this->blade('<x-product-card :product="$product" />', ['product' => $product->fresh()])
            ->assertSee('Alert at')
            ->assertDontSee('pb-pill--alert', false);

        $product->update(['notify_price' => 500]);
        $this->blade('<x-product-card :product="$product" />', ['product' => $product->fresh()])
            ->assertSee('Target price hit')
            ->assertSee('pb-pill pb-pill--alert', false);
    }

    /**
     * "Ignore if under" sets the low end of the unusual check. A price at or above it is real.
     */
    public function test_ignore_if_under_sets_the_low_end_of_the_unusual_check(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = $this->productWithPrices($prices);

        $this->assertSame(1, ProductCardDto::fromProduct($product)->outlierCount);

        $product->update(['ignore_price_below' => 30]);
        $this->assertSame(0, ProductCardDto::fromProduct($product->fresh())->outlierCount);

        $product->update(['ignore_price_below' => 50]);
        $this->assertSame(1, ProductCardDto::fromProduct($product->fresh())->outlierCount);
    }

    /**
     * The range compares the pack price. With a price factor the meter compares
     * unit prices, so the range cannot apply and the default check stays.
     */
    public function test_the_range_does_not_apply_to_unit_prices(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = $this->productWithPrices($prices);
        $product->update(['ignore_price_below' => 30]);
        $product->urls()->update(['price_factor' => 2]);

        $this->assertSame(1, ProductCardDto::fromProduct($product->fresh())->outlierCount);
    }
}
