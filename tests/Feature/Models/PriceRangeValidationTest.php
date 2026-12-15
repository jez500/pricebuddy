<?php

namespace Tests\Feature\Models;

use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Enums\CheckFailureReason;
use App\Enums\ExchangeRateProvider;
use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Services\Dashboard\DashboardSections;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\CurrencyConversionTrait;

/**
 * A product's price range stops bad scrapes. A check that finds a price
 * outside the range saves no price and counts as a failed check.
 */
class PriceRangeValidationTest extends TestCase
{
    use CurrencyConversionTrait;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::$settings = null;
        $this->user = User::factory()->create();
    }

    /**
     * A listing on a product with the given price range.
     */
    private function listing(?float $below, ?float $above, array $attributes = []): Url
    {
        $product = Product::factory()->for($this->user)->create(array_merge([
            'ignore_price_below' => $below,
            'ignore_price_above' => $above,
        ], $attributes));

        return Url::factory()->for($product)->create();
    }

    public function test_a_price_under_the_range_is_not_saved(): void
    {
        $url = $this->listing(below: 5, above: null);

        $this->assertNull($url->updatePrice(1));

        $this->assertSame(0, $url->prices()->count());
        $this->assertTrue($url->fresh()->last_check_failed);
        $this->assertSame(CheckFailureReason::PriceBelowRange, $url->fresh()->last_check_reason);
    }

    public function test_a_price_over_the_range_is_not_saved(): void
    {
        $url = $this->listing(below: null, above: 100);

        $this->assertNull($url->updatePrice(5000));

        $this->assertSame(0, $url->prices()->count());
        $this->assertSame(CheckFailureReason::PriceAboveRange, $url->fresh()->last_check_reason);
    }

    public function test_a_price_in_the_range_is_saved(): void
    {
        $url = $this->listing(below: 5, above: 100);

        $this->assertNotNull($url->updatePrice(60));

        $this->assertSame(1, $url->prices()->count());
        $this->assertFalse($url->fresh()->last_check_failed);
        $this->assertNull($url->fresh()->last_check_reason);
    }

    public function test_the_limits_include_the_amounts(): void
    {
        $url = $this->listing(below: 5, above: 100);

        $this->assertNotNull($url->updatePrice(5));
        $this->assertNotNull($url->updatePrice(100));
    }

    public function test_a_bad_price_keeps_the_last_good_price_and_sends_no_alert(): void
    {
        Notification::fake();
        $url = $this->listing(below: 5, above: null, attributes: ['notify_price' => 50]);
        $url->updatePrice(60);

        $url->updatePrice(1);

        $cache = $url->product->fresh()->getPriceCache()->first();
        $this->assertSame(60.0, $cache->getPrice());
        $this->assertFalse($cache->isLastScrapeSuccessful());
        $this->assertSame(CheckFailureReason::PriceBelowRange, $cache->getCheckFailureReason());
        Notification::assertNothingSent();
    }

    public function test_a_good_check_clears_the_reason(): void
    {
        $url = $this->listing(below: 5, above: null);
        $url->updatePrice(1);

        $url->updatePrice(60);

        $this->assertNull($url->fresh()->last_check_reason);
        $this->assertNull($url->product->fresh()->getPriceCache()->first()->getCheckFailureReason());
    }

    public function test_needs_attention_shows_the_reason(): void
    {
        $url = $this->listing(below: 5, above: null);
        $url->updatePrice(60);
        $url->updatePrice(1);

        $rows = (new DashboardSections($this->user))->failedListings();

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Ignore if under', $rows[0]['detail']);
        $this->assertStringContainsString('last good price', $rows[0]['detail']);
    }

    public function test_the_form_saves_the_range(): void
    {
        $product = Product::factory()->for($this->user)->create();
        $this->actingAs($this->user);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['ignore_price_below' => 5, 'ignore_price_above' => 100])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame(5.0, $product->ignore_price_below);
        $this->assertSame(100.0, $product->ignore_price_above);
    }

    public function test_the_form_rejects_an_upper_limit_under_the_lower_limit(): void
    {
        $product = Product::factory()->for($this->user)->create();
        $this->actingAs($this->user);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['ignore_price_below' => 50, 'ignore_price_above' => 10])
            ->call('save')
            ->assertHasFormErrors(['ignore_price_above']);
    }

    public function test_the_api_rejects_an_upper_limit_under_the_lower_limit(): void
    {
        $product = Product::factory()->for($this->user)->create();
        $this->actingAs($this->user);

        $this->putJson("/api/products/{$product->id}", [
            'title' => $product->title,
            'image' => $product->image,
            'ignore_price_below' => 50,
            'ignore_price_above' => 10,
        ])->assertJsonValidationErrors(['ignore_price_above']);

        $this->putJson("/api/products/{$product->id}", [
            'title' => $product->title,
            'image' => $product->image,
            'ignore_price_above' => 10,
        ])->assertSuccessful();

        $this->assertSame(10.0, $product->fresh()->ignore_price_above);
    }

    /**
     * An update can send one limit. The API checks it against the stored limit,
     * so the product never has a range that rejects every price.
     */
    public function test_the_api_checks_one_new_limit_against_the_stored_limit(): void
    {
        $product = Product::factory()->for($this->user)->create(['ignore_price_below' => 50, 'ignore_price_above' => 100]);
        $this->actingAs($this->user);
        $base = ['title' => $product->title, 'image' => $product->image];

        $this->putJson("/api/products/{$product->id}", [...$base, 'ignore_price_above' => 10])
            ->assertJsonValidationErrors(['ignore_price_above']);
        $this->putJson("/api/products/{$product->id}", [...$base, 'ignore_price_below' => 200])
            ->assertJsonValidationErrors(['ignore_price_above']);
        $this->assertSame([50.0, 100.0], [$product->fresh()->ignore_price_below, $product->fresh()->ignore_price_above]);

        $this->putJson("/api/products/{$product->id}", [...$base, 'ignore_price_below' => null, 'ignore_price_above' => 10])
            ->assertSuccessful();
        $this->assertSame(10.0, $product->fresh()->ignore_price_above);
    }

    /**
     * The form takes the range in the default currency. A price in another
     * currency is converted before the check, as for the target price alert.
     */
    public function test_a_price_in_another_currency_is_converted_before_the_check(): void
    {
        $this->enableCurrencyConversion(ExchangeRateProvider::Manual, [['currency' => 'USD', 'rate' => 1.5]]);
        $product = Product::factory()->for($this->user)->create(['ignore_price_below' => 120, 'ignore_price_above' => 200]);
        $url = Url::factory()->for($product)->create(['store_id' => $this->storeInCurrency('USD')->id]);

        // 100 USD is 150 CAD, in the range. Without conversion, 100 is under 120.
        $this->assertNotNull($url->updatePrice(100));
        $this->assertSame(1, $url->prices()->count());

        // 150 USD is 225 CAD, over the range. Without conversion, 150 is in it.
        $this->assertNull($url->updatePrice(150));
        $this->assertSame(1, $url->prices()->count());
        $this->assertSame(CheckFailureReason::PriceAboveRange, $url->fresh()->last_check_reason);
    }
}
