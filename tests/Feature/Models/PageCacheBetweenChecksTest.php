<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A page kept by one price check must be gone by the product's next check, or that
 * check saves the old price again.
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

    public function test_an_hourly_check_reads_the_new_price(): void
    {
        $product = $this->makeProduct(3600);

        $this->assertSame([100.0, 80.0], $this->pricesOfTwoChecks($product, 3600 + 300));
    }

    public function test_a_check_on_an_hourly_schedule_reads_the_new_price(): void
    {
        SettingsHelper::setSetting('scrape_schedule', '0 * * * *');
        $this->travelTo(now()->startOfHour()->addSeconds(5));

        $this->assertSame([100.0, 80.0], $this->pricesOfTwoChecks($this->makeProduct(null), 3600));
    }

    public function test_listings_of_one_page_still_share_it_within_a_check(): void
    {
        $product = $this->makeProduct(3600);
        $this->addListing($product);

        $this->check($product);

        Http::assertSentCount(1);
    }

    public function test_the_setting_still_limits_how_long_a_page_is_kept(): void
    {
        SettingsHelper::setSetting('scrape_cache_ttl', 10);
        $product = $this->makeProduct(86400);

        $this->assertSame([100.0, 80.0], $this->pricesOfTwoChecks($product, 11 * 60));
    }

    /**
     * @return array<int, float>
     */
    protected function pricesOfTwoChecks(Product $product, int $secondsBetween): array
    {
        $this->check($product);
        $this->shopPrice = '80.00';
        $this->travel($secondsBetween)->seconds();
        $this->check($product);

        return $product->urls()->firstOrFail()->prices()->reorder('id')->pluck('price')->map(fn ($price): float => (float) $price)->all();
    }

    protected function check(Product $product): void
    {
        $product->scheduleNextCheck();
        $product->refresh()->updatePrices();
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
