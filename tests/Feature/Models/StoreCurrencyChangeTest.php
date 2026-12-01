<?php

namespace Tests\Feature\Models;

use App\Jobs\RefreshStoreProductCaches;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Each product's price cache holds the currency and locale of each listing.
 * A change to a store's currency or locale rebuilds the caches of its products.
 */
class StoreCurrencyChangeTest extends TestCase
{
    use RefreshDatabase;

    private function storeWithProduct(): array
    {
        $product = Product::factory()
            ->for(User::factory())
            ->addUrlWithPrices('https://currency.example/item', [100.0])
            ->create();
        /** @var Store $store */
        $store = $product->urls()->firstOrFail()->store;
        $store->update(['settings' => array_merge((array) $store->settings, ['locale_settings' => ['locale' => 'en_AU', 'currency' => 'AUD']])]);
        $product->updatePriceCache();

        return [$store->fresh(), $product->fresh()];
    }

    public function test_a_currency_change_rebuilds_the_price_cache_of_its_products(): void
    {
        [$store, $product] = $this->storeWithProduct();
        $this->assertSame('AUD', $product->getPriceCache()->first()->getCurrency());

        $store->update(['settings' => array_merge((array) $store->settings, ['locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']])]);

        $this->assertSame('USD', $product->fresh()->getPriceCache()->first()->getCurrency());
        $this->assertSame('en_US', $product->fresh()->getPriceCache()->first()->getLocale());
    }

    public function test_the_rebuild_runs_in_batches_until_every_product_is_done(): void
    {
        [$store, $first] = $this->storeWithProduct();
        $second = Product::factory()->for(User::factory())->create();
        $second->urls()->create(['url' => 'https://currency.example/second', 'store_id' => $store->id]);
        $second->urls()->firstOrFail()->prices()->create(['price' => 50, 'unit_price' => 50, 'store_id' => $store->id]);
        RefreshStoreProductCaches::$batchSize = 1;

        try {
            $store->update(['settings' => array_merge((array) $store->settings, ['locale_settings' => ['locale' => 'en_US', 'currency' => 'USD']])]);
        } finally {
            RefreshStoreProductCaches::$batchSize = 50;
        }

        $this->assertSame('USD', $first->fresh()->getPriceCache()->first()->getCurrency());
        $this->assertSame('USD', $second->fresh()->getPriceCache()->first()->getCurrency());
    }

    public function test_other_store_changes_do_not_rebuild_the_caches(): void
    {
        [$store] = $this->storeWithProduct();
        Queue::fake();

        $store->update(['name' => 'Renamed', 'settings' => array_merge((array) $store->settings, ['test_url' => 'https://currency.example/other'])]);

        Queue::assertNotPushed(RefreshStoreProductCaches::class);
    }
}
