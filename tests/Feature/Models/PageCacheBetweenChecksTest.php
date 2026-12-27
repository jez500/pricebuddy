<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\PriceFetcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A price check reads the store's current price, whatever read the page before it.
 */
class PageCacheBetweenChecksTest extends TestCase
{
    use RefreshDatabase;

    protected string $shopPrice = '100.00';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('price_buddy.allow_private_scrape_hosts', true);
        SettingsHelper::setSetting('scrape_cache_ttl', 720);
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['shop.example.com/*' => fn () => Http::response(
            '<html><head><title>Drill</title><meta property="price" content="'.$this->shopPrice.'"></head></html>'
        )]);
    }

    public function test_a_scheduled_check_reads_the_new_price(): void
    {
        $product = $this->makeProduct(3600);

        // The sync queue runs the check before the next one is scheduled.
        foreach (['100.00', '80.00'] as $this->shopPrice) {
            PriceFetcherService::new()->updateDuePrices();
            $this->travel(3600 + 300)->seconds();
        }

        $this->assertSame([100.0, 80.0], $this->savedPrices($product));
    }

    public function test_a_check_of_one_listing_reads_the_new_price(): void
    {
        $product = $this->makeProduct(null);

        foreach (['100.00', '80.00'] as $this->shopPrice) {
            $product->urls()->firstOrFail()->updatePrice();
        }

        $this->assertSame([100.0, 80.0], $this->savedPrices($product));
    }

    public function test_the_first_check_does_not_use_the_page_that_added_the_product(): void
    {
        $this->makeProduct(null);
        $url = Url::createFromUrl('https://shop.example.com/new-drill', userId: User::factory()->create()->getKey());
        $this->shopPrice = '80.00';

        $url->product->updatePrices();

        $this->assertSame([100.0, 80.0], $this->savedPrices($url->product));
    }

    public function test_listings_of_one_page_share_its_fetch(): void
    {
        $product = $this->makeProduct(3600);
        $this->addListing($product);

        $product->updatePrices();
        Http::assertSentCount(1);

        $product->refresh()->updatePrices();
        Http::assertSentCount(2);
    }

    /**
     * @return array<int, float>
     */
    protected function savedPrices(Product $product): array
    {
        return $product->urls()->firstOrFail()->prices()->reorder('id')->pluck('price')->map(fn ($price): float => (float) $price)->all();
    }

    protected function makeProduct(?int $interval): Product
    {
        $product = Product::factory()->create(['refresh_interval' => $interval]);
        $this->addListing($product);

        return $product;
    }

    protected function addListing(Product $product): void
    {
        $store = Store::query()->first() ?? Store::factory()->create([
            'domains' => [['domain' => 'shop.example.com']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => 'meta[property=price]|content'],
            ],
        ]);

        Url::factory()->create(['url' => 'https://shop.example.com/drill', 'product_id' => $product->getKey(), 'store_id' => $store->getKey()]);
    }
}
