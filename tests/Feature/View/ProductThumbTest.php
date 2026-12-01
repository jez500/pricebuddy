<?php

namespace Tests\Feature\View;

use App\Filament\Resources\ProductResource;
use App\Filament\Widgets\ProductStats;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * One thumbnail component for every product image: a white, rounded well
 * that links to the product.
 */
class ProductThumbTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [120.0, 100.0])
            ->create(['user_id' => $this->user->id, 'title' => 'Amazon Echo', 'image' => 'https://example.com/echo.png']);
    }

    public function test_the_thumb_links_to_the_product(): void
    {
        $this->blade('<x-product-thumb :product="$product" />', ['product' => $this->product])
            ->assertSee('class="pb-thumb pb-thumb--md"', false)
            ->assertSee('href="'.$this->product->view_url.'"', false)
            ->assertSee('src="https://example.com/echo.png"', false)
            ->assertSee('/images/placeholder.png', false);
    }

    public function test_the_link_is_hidden_from_the_keyboard_because_the_title_links_too(): void
    {
        $this->blade('<x-product-thumb :product="$product" />', ['product' => $this->product])
            ->assertSee('tabindex="-1"', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('alt=""', false);
    }

    public function test_the_thumb_takes_a_size(): void
    {
        $this->blade('<x-product-thumb :product="$product" size="lg" />', ['product' => $this->product])
            ->assertSee('pb-thumb--lg', false);
    }

    /**
     * A products table row is a link already. A link inside a link is not valid HTML.
     */
    public function test_the_thumb_can_render_without_a_link(): void
    {
        $this->blade('<x-product-thumb :product="$product" :link="false" />', ['product' => $this->product])
            ->assertSee('<span class="pb-thumb pb-thumb--md"', false)
            ->assertDontSee('href=', false);
    }

    public function test_the_product_card_and_its_compare_modal_use_the_thumb(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" />', ['product' => $this->product->fresh()]);

        $this->assertSame(2, substr_count($html, 'pb-thumb pb-thumb--md'));
        $this->assertStringNotContainsString('pb-card__thumb', $html);
    }

    public function test_the_products_table_uses_the_thumb_without_a_link(): void
    {
        $this->get(ProductResource::getUrl('index'))
            ->assertSuccessful()
            ->assertSee('<span class="pb-thumb pb-thumb--sm"', false);
    }

    public function test_the_product_page_heading_uses_the_large_thumb(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product]))
            ->assertSuccessful()
            ->assertSee('<span class="pb-thumb pb-thumb--lg pb-product-head__thumb"', false);
    }

    public function test_good_to_buy_rows_link_the_thumb_and_drop_the_verdict_pill(): void
    {
        $product = $this->product->fresh();
        $insights = $product->insights_cache ?? [];
        $insights['dealScore'] = [
            'score' => 9, 'verdictKey' => 'great', 'verdict' => 'Great',
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ];
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        $html = Livewire::test(ProductStats::class)->html();
        $deals = substr($html, strpos($html, 'pb-dash-deals'));
        $deals = substr($deals, 0, strpos($deals, '</section>'));

        $this->assertStringContainsString('pb-dash-deal', $deals);
        $this->assertStringContainsString('class="pb-thumb pb-thumb--md"', $deals);
        $this->assertStringContainsString('href="'.$product->view_url.'"', $deals);
        $this->assertStringNotContainsString('pb-pill', $deals);
    }
}
