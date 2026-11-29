<?php

namespace Tests\Feature\View;

use App\Dto\ProductCardDto;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard product card: the summary line under the price, and the
 * sparkline in the footer.
 */
class ProductCardSummaryTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_the_delta_sits_under_the_price_and_the_summary_sits_in_the_footer(): void
    {
        $product = $this->productWithPrices([10.0, 20.0, 30.0, 60.0]);
        $card = ProductCardDto::fromProduct($product);

        $this->assertNotNull($card->meterSummary);
        $this->assertNotNull($card->deltaText);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSeeInOrder([
                'pb-card__price-row',
                'pb-card__pack pb-card__delta-line',
                $card->deltaText,
                'pb-meter',
                'pb-card__foot',
                'pb-card__summary',
                $card->meterSummary,
            ], false)
            ->assertDontSee('pb-meter__summary', false);
    }

    public function test_the_summary_and_the_delta_use_the_price_tone(): void
    {
        $dear = $this->productWithPrices([10.0, 20.0, 30.0, 60.0]);
        $cheap = $this->productWithPrices([60.0, 50.0, 40.0, 10.0]);

        $this->assertSame('bad', ProductCardDto::fromProduct($dear)->priceTone);
        $this->assertSame('good', ProductCardDto::fromProduct($cheap)->priceTone);

        $this->blade('<x-product-card :product="$product" />', ['product' => $dear])
            ->assertSee('pb-card__summary pb-tone-bad', false)
            ->assertSee('pb-card__delta-line pb-tone-bad', false);
        $this->blade('<x-product-card :product="$product" />', ['product' => $cheap])
            ->assertSee('pb-card__summary pb-tone-good', false)
            ->assertSee('pb-card__delta-line pb-tone-good', false);
    }

    public function test_the_summary_is_muted_at_the_usual_price(): void
    {
        $product = $this->productWithPrices([20.0, 20.0, 20.0]);

        $this->assertSame('flat', ProductCardDto::fromProduct($product)->priceTone);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])
            ->assertSee('pb-card__summary pb-tone-muted', false);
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
}
