<?php

namespace Tests\Feature\Filament;

use App\Dto\ProductCardDto;
use App\Enums\StockStatus;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\ProductUrlStats;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ViewProductOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function product(): Product
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [120.0, 100.0])
            ->create(['user_id' => $this->user->id]);

        // Keep the rest of the insights cache: the Insights tab renders from it.
        $insights = $product->insights_cache ?? [];
        $insights['dealScore'] = [
            'score' => 8.0, 'verdictKey' => 'good', 'verdict' => 'Good price',
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ];
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        return $product->fresh();
    }

    public function test_overview_shows_the_verdict_panel_with_a_buy_button(): void
    {
        $product = $this->product();
        $store = $product->getPriceCache()->first()->getStoreName();

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('pb-verdict', false)
            ->assertSee('Good price')
            ->assertSee('Buy now at '.$store)
            ->assertSee('pb-btn-neutral pb-btn-buy', false)
            ->assertSee('href="https://example.com/item"', false)
            ->assertSee('product-price-summary', false);
    }

    public function test_meter_summary_states_the_distance_from_the_average(): void
    {
        $this->assertSame('41% below average', ProductCardDto::meterSummary(21, 35.67));
        $this->assertSame('74% above average', ProductCardDto::meterSummary(62, 35.67));
        $this->assertSame('About average', ProductCardDto::meterSummary(35, 35.67));
        $this->assertNull(ProductCardDto::meterSummary(10, 0));
    }

    public function test_meter_states_the_verdict_and_colours_only_the_dot(): void
    {
        // Prices 120 then 100: the average is 110, so today is 9% below it.
        $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))
            ->assertOk()
            ->assertSee('9% below average')
            ->assertSee('pb-meter__dot pb-meter__dot--good', false);
    }

    public function test_overview_tabs_are_overview_insights_and_price_history(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))
            ->assertOk()
            ->assertSeeInOrder(['Overview', 'Insights', 'Price history']);
    }

    public function test_where_to_buy_lists_each_listing_with_actions(): void
    {
        $product = $this->product();

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSee('Where to buy')
            ->assertSeeHtml('href="https://example.com/item"')
            ->assertSeeHtml("mountAction('edit'")
            ->assertSeeHtml("mountAction('fetch'")
            ->assertSeeHtml("mountAction('delete'");
    }

    /**
     * The table shows pack prices when any listing is a pack, also when the
     * cheapest listing is a single item.
     */
    public function test_where_to_buy_shows_pack_prices_when_any_listing_is_a_pack(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/single', [10, 10])
            ->addUrlWithPrices('https://example.org/six-pack', [72, 72], 6)
            ->create(['user_id' => $this->user->id]);

        Livewire::test(ProductUrlStats::class, ['record' => $product->fresh()])
            ->assertSee('Pack price')
            ->assertSee('$72.00');
    }

    /**
     * An out-of-stock pack shows its pack price as well as its unit price.
     */
    public function test_an_out_of_stock_pack_shows_its_pack_price(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/single', [10, 10])
            ->addUrlWithPrices('https://example.org/six-pack', [72, 66], 6, StockStatus::OutOfStock)
            ->create(['user_id' => $this->user->id]);

        Livewire::test(ProductUrlStats::class, ['record' => $product->fresh()])
            ->assertSee('$11.00')
            ->assertSee('$66.00');
    }
}
