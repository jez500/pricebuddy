<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ProductCardDetail;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\CurrencyConversionTrait;

class ProductCardDetailTest extends TestCase
{
    use CurrencyConversionTrait;
    use RefreshDatabase;

    private function scheduledProduct(): Product
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // A future check with price history so both the live countdown and the
        // static label branches have data to render.
        $product = Product::factory()->create([
            'user_id' => $user->id,
            'refresh_interval' => 7200,
            'price_cache' => [['price' => 100.0, 'date' => now()->toDateString(), 'history' => []]],
        ]);

        $product->forceFill(['next_check_at' => now()->addMinutes(70)])->saveQuietly();

        return $product;
    }

    public function test_live_countdown_shown_by_default(): void
    {
        $product = $this->scheduledProduct();

        // `setInterval` only appears in the live-countdown Alpine component.
        Livewire::test(ProductCardDetail::class, ['product' => $product])
            ->assertSee('Next check')
            ->assertSee('setInterval');
    }

    public function test_static_next_check_shown_when_countdown_disabled(): void
    {
        $product = $this->scheduledProduct();

        Livewire::test(ProductCardDetail::class, ['product' => $product, 'showNextCheck' => false])
            ->assertSee('Next check')
            ->assertSee($product->nextCheckShortLabel())
            ->assertDontSee('setInterval');
    }

    public function test_compare_mode_lists_every_listing_cheapest_first_with_actions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/dear', [120.0])
            ->addUrlWithPrices('https://example.org/cheap', [80.0])
            ->create(['user_id' => $user->id]);

        $html = Livewire::test(ProductCardDetail::class, ['product' => $product->fresh(), 'compare' => true, 'showNextCheck' => false])
            ->assertSeeHtml('pb-compare')
            ->assertSee('Cheapest')
            ->assertSee(['Low', 'Average', 'High', 'Next check'])
            ->assertSee('Open product page')
            ->assertSeeHtml('href="https://example.org/cheap"')
            ->assertSeeHtml('href="https://example.com/dear"')
            ->html();

        $this->assertLessThan(
            strpos($html, 'https://example.com/dear'),
            strpos($html, 'https://example.org/cheap'),
            'The cheapest listing must come first.',
        );
    }

    public function test_compare_mode_is_always_open(): void
    {
        $product = $this->scheduledProduct();

        Livewire::test(ProductCardDetail::class, ['product' => $product, 'compare' => true])
            ->assertDontSeeHtml('x-show="expanded"');
    }

    /**
     * Without currency conversion, listings in two currencies are not ranked, so
     * none of them is marked the cheapest.
     */
    public function test_compare_mode_marks_no_cheapest_listing_when_the_currencies_differ(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->enableCurrencyConversion(enabled: false, currency: 'AUD');

        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/dear', [120.0])
            ->addUrlWithPrices('https://example.org/cheap', [80.0])
            ->create(['user_id' => $user->id]);
        $product->urls()->where('url', 'https://example.org/cheap')->firstOrFail()->store
            ->update(['settings' => ['locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']]]);
        $product->updatePriceCache();

        Livewire::test(ProductCardDetail::class, ['product' => $product->fresh(), 'compare' => true, 'showNextCheck' => false])
            ->assertSeeHtml('pb-compare')
            ->assertDontSee('Cheapest')
            ->assertDontSeeHtml('is-cheapest');
    }
}
