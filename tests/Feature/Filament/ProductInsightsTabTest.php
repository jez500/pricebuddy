<?php

namespace Tests\Feature\Filament;

use App\Enums\StockStatus;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryChart;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductInsightsTabTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_insights_tab_renders_modules_for_a_product_with_history(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50, 45, 42])
            ->create(['notify_price' => 40, 'user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Insights')
            ->assertSee('Should I buy right now?')
            ->assertSee('How often is it this cheap?')
            ->assertSee('Which store is usually cheaper?')
            ->assertSee('Your target')
            ->assertSee('Recent price changes')
            ->assertSee('In stock over time')
            ->assertSee('Best month to buy')
            ->assertSee('12-month low');
    }

    public function test_the_hero_is_tinted_by_the_verdict_not_always_green(): void
    {
        // Rising to its highest ever price: the answer is "wait", so the card must use
        // the bad-price tint, never the good-price one. 15 days give a confident verdict.
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', range(40, 68, 2))
            ->create(['user_id' => $this->user->getKey()]);

        $response = $this->get(ProductResource::getUrl('view', ['record' => $product]))->assertOk();

        $response->assertSee('pb-ins-hero--bad', escape: false)
            ->assertDontSee('pb-ins-hero--good', escape: false)
            ->assertSee("Wait — it's expensive right now");
    }

    public function test_a_good_deal_uses_the_good_price_tint(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', range(68, 40, -2))
            ->create(['user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Great time to buy')
            ->assertSee('pb-ins-hero--good', escape: false);
    }

    /**
     * The tint follows the pill. "Too early" is neutral, so the hero is too.
     */
    public function test_a_product_with_no_verdict_yet_is_tinted_neutrally(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [50, 50, 50])
            ->create(['user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Too early')
            ->assertSee('pb-ins-hero--flat', escape: false)
            ->assertDontSee('pb-ins-hero--good', escape: false);
    }

    public function test_insights_tab_shows_empty_state_without_history(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Not enough price history yet');
    }

    public function test_the_charts_have_text_for_screen_readers(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50, 45, 42])
            ->create(['notify_price' => 40, 'user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('class="pb-ins-bars" aria-hidden="true"', false)
            ->assertSee('role="progressbar"', false)
            ->assertSee("(today's price)");
    }

    public function test_the_target_card_says_when_nothing_is_in_stock(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50, 45, 42], availability: StockStatus::OutOfStock)
            ->create(['notify_price' => 40, 'user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('No listing in stock')
            ->assertDontSeeText('Now $0.00');
    }

    public function test_the_target_card_waits_for_a_check_when_the_target_is_new(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50, 45, 42])
            ->create(['notify_price' => null, 'notify_percent' => null, 'user_id' => $this->user->getKey()]);

        // The target is set without a rebuild of the insights, as an API update can do.
        $product->forceFill(['notify_price' => 40])->saveQuietly();

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Progress shows after the next price check.')
            ->assertDontSee('Set a target price on this product');
    }

    public function test_the_target_card_names_a_percent_alert(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50, 45, 42])
            ->create(['notify_price' => null, 'notify_percent' => 20, 'user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Your alert is set at 20% off the first price.');
    }

    /**
     * Each store keeps one colour: the share bars use the store's line colour
     * from the price chart, whatever order the rows are in.
     */
    public function test_store_share_bars_use_the_chart_colour_of_each_store(): void
    {
        // The second listing is cheaper today, so it is the first share row.
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [50, 60, 70])
            ->addUrlWithPrices('https://example-b.com/p', [55, 52, 40])
            ->create(['user_id' => $this->user->getKey()]);
        $urlIds = $product->urls()->orderBy('id')->pluck('id')->all();

        $first = PriceHistoryChart::storeColor($urlIds[0], $urlIds);
        $second = PriceHistoryChart::storeColor($urlIds[1], $urlIds);

        $this->assertNotSame($first, $second);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSeeInOrder([
                'pb-ins-share__fill',
                'background: rgb('.$second.')',
                'pb-ins-share__fill',
                'background: rgb('.$first.')',
            ], false);
    }

    /**
     * The comparison with the average stays neutral, as on Overview. Today's
     * band in the histogram takes the verdict colour.
     */
    public function test_today_vs_average_is_neutral_and_the_band_follows_the_verdict(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', range(40, 68, 2))
            ->create(['user_id' => $this->user->getKey()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('pb-tile__value pb-tone-flat', false)
            ->assertSee('is-current is-bad', false);
    }

    /**
     * Without conversion, the insights use the currency of the listing in
     * stock, not the currency of the first listing.
     */
    public function test_insights_use_the_currency_of_the_listing_in_stock(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [90, 95, 99, 98, 97, 96], availability: StockStatus::OutOfStock)
            ->addUrlWithPrices('https://example-b.de/p', [80, 75, 72, 74, 71, 70])
            ->create(['user_id' => $this->user->getKey()]);
        /** @var Store $store */
        $store = $product->urls()->where('url', 'like', '%example-b.de%')->firstOrFail()->store;
        $store->update(['settings' => ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]]);
        $product->updatePriceCache();
        $product->updateInsightsCache();

        $this->get(ProductResource::getUrl('view', ['record' => $product, 'tab' => 'insights']))
            ->assertOk()
            ->assertSee('€70.00')
            ->assertDontSee('$70.00');
    }
}
