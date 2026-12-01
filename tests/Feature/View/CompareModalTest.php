<?php

namespace Tests\Feature\View;

use App\Dto\ProductCardDto;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The "compare stores" modal on a dashboard product card, from the
 * "Dashboard · compare stores" design board.
 */
class CompareModalTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->product = Product::factory()
            ->addUrlWithPrices('https://example.com/dear', [120.0, 110.0, 100.0])
            ->addUrlWithPrices('https://example.org/cheap', [90.0, 85.0, 80.0])
            ->create(['user_id' => $user->id, 'title' => 'Amazon Echo (4th gen)']);
    }

    public function test_the_modal_header_has_a_thumbnail_and_the_title_as_its_label(): void
    {
        $modalId = 'compare-'.$this->product->id.'-section';

        $this->blade('<x-product-card :product="$product" />', ['product' => $this->product->fresh()])
            ->assertSee('pb-compare-modal__head', false)
            ->assertSeeInOrder(['pb-compare-modal__head', 'pb-thumb pb-thumb--md'], false)
            ->assertSee('aria-labelledby="'.$modalId.'-heading"', false)
            ->assertSee('<h2 id="'.$modalId.'-heading" class="pb-compare-modal__title">Amazon Echo (4th gen)</h2>', false);
    }

    public function test_the_modal_header_shows_the_verdict_and_the_price_delta(): void
    {
        $product = $this->product->fresh();
        $card = ProductCardDto::fromProduct($product);

        $view = $this->blade('<x-product-card :product="$product" />', ['product' => $product]);

        $view->assertSee('pb-compare-modal__meta', false);

        if ($card->verdict) {
            $view->assertSeeInOrder(['pb-compare-modal__meta', $card->verdictLabel], false);
        }

        if ($card->deltaText) {
            $view->assertSeeInOrder(['pb-compare-modal__meta', $card->deltaText], false);
        }
    }

    public function test_the_modal_does_not_use_the_default_filament_heading(): void
    {
        $this->blade('<x-product-card :product="$product" />', ['product' => $this->product->fresh()])
            ->assertDontSee('fi-modal-heading', false);
    }

    /**
     * One product can show in a dashboard section and in the watchlist. Each
     * card has its own comparison dialog.
     */
    public function test_each_placement_has_its_own_comparison_dialog(): void
    {
        $product = $this->product->fresh();

        $this->blade('<x-product-card :product="$product" placement="recently_dropped" />', ['product' => $product])
            ->assertSee('id="compare-'.$product->id.'-recently_dropped-heading"', false);
        $this->blade('<x-product-card :product="$product" placement="watchlist" />', ['product' => $product])
            ->assertSee('id="compare-'.$product->id.'-watchlist-heading"', false);
    }
}
