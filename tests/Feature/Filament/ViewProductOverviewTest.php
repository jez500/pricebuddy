<?php

namespace Tests\Feature\Filament;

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
}
