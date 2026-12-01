<?php

namespace Tests\Feature\Services;

use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Services\ProductListSegments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\DealScoreTrait;

class ProductListSegmentsTest extends TestCase
{
    use DealScoreTrait, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function productWithVerdict(string $verdictKey, array $attributes = []): Product
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), [100.0, 90.0])
            ->create(array_merge(['user_id' => $this->user->id, 'paused' => false], $attributes));

        return $this->setDealScore($product, [
            'score' => 5.0, 'verdictKey' => $verdictKey, 'verdict' => $verdictKey,
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ]);
    }

    public function test_good_segment_holds_great_and_good_verdicts(): void
    {
        $great = $this->productWithVerdict('great');
        $good = $this->productWithVerdict('good');
        $this->productWithVerdict('pricey');

        $ids = (new ProductListSegments($this->user))->ids('good');

        $this->assertEqualsCanonicalizing([$great->id, $good->id], $ids);
    }

    public function test_good_segment_skips_low_confidence_and_out_of_stock_products(): void
    {
        $good = $this->productWithVerdict('good');

        $lowConfidence = Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), [100.0, 90.0])
            ->create(['user_id' => $this->user->id, 'paused' => false]);
        $this->setDealScore($lowConfidence, ['verdictKey' => 'great', 'lowConfidence' => true]);

        $outOfStock = Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), [100.0, 90.0], availability: StockStatus::OutOfStock)
            ->create(['user_id' => $this->user->id, 'paused' => false]);
        $this->setDealScore($outOfStock, ['verdictKey' => 'great']);

        $ids = (new ProductListSegments($this->user))->ids('good');

        $this->assertSame([$good->id], $ids);
    }

    public function test_alerts_segment_holds_products_with_a_target(): void
    {
        $byPrice = $this->productWithVerdict('average', ['notify_price' => 50]);
        $byPercent = $this->productWithVerdict('average', ['notify_percent' => 10]);
        // The factory sets a target and a percentage, so these clear them.
        $byStock = $this->productWithVerdict('average', ['notify_price' => null, 'notify_percent' => null, 'notify_in_stock' => true]);
        $byChange = $this->productWithVerdict('average', ['notify_price' => null, 'notify_percent' => null, 'notify_on_change' => true]);
        $this->productWithVerdict('average', ['notify_price' => null, 'notify_percent' => null]);

        $ids = (new ProductListSegments($this->user))->ids('alerts');

        $this->assertEqualsCanonicalizing([$byPrice->id, $byPercent->id, $byStock->id, $byChange->id], $ids);
    }

    public function test_attention_segment_holds_active_products_with_a_failed_listing(): void
    {
        $failed = $this->productWithVerdict('average');
        $cache = $failed->price_cache;
        $cache[0]['last_scrape'] = now()->subDays(2)->toDateTimeString();
        $failed->forceFill(['price_cache' => $cache])->saveQuietly();

        $pausedFailed = $this->productWithVerdict('average', ['paused' => true]);
        $pausedCache = $pausedFailed->price_cache;
        $pausedCache[0]['last_scrape'] = now()->subDays(2)->toDateTimeString();
        $pausedFailed->forceFill(['price_cache' => $pausedCache])->saveQuietly();

        // The factory dates the newest price one day back, so mark this one as freshly checked.
        $healthy = $this->productWithVerdict('average');
        $healthyCache = $healthy->price_cache;
        $healthyCache[0]['last_scrape'] = now()->toDateTimeString();
        $healthy->forceFill(['price_cache' => $healthyCache])->saveQuietly();

        $this->assertSame([$failed->id], (new ProductListSegments($this->user))->ids('attention'));
    }

    public function test_paused_segment_and_counts(): void
    {
        $paused = $this->productWithVerdict('great', ['paused' => true]);
        $this->productWithVerdict('pricey');

        $segments = new ProductListSegments($this->user);

        $this->assertSame([$paused->id], $segments->ids('paused'));
        $this->assertSame(2, $segments->count('all'));
        $this->assertSame(1, $segments->count('good'));
        $this->assertSame(1, $segments->count('paused'));
    }

    /**
     * The tabs read the segments on every request, so the IDs are cached until
     * one of the user's products changes.
     */
    public function test_the_segments_are_cached_until_a_product_changes(): void
    {
        $product = $this->productWithVerdict('great', ['paused' => true]);
        $this->assertSame(1, (new ProductListSegments($this->user))->count('paused'));

        // A write that skips the model and keeps updated_at does not clear the cache.
        DB::table('products')->where('id', $product->id)->update(['paused' => false, 'updated_at' => $product->updated_at]);
        $this->assertSame(1, (new ProductListSegments($this->user))->count('paused'));

        // A model save clears it.
        $product->update(['paused' => false]);
        $this->assertSame(0, (new ProductListSegments($this->user))->count('paused'));

        // Each user has one cache entry, so a rebuild replaces the old entry.
        $this->assertSame([], Cache::get('product-list-segments:'.$this->user->id)['ids']['paused']);

        // A quiet price cache rebuild clears it too.
        DB::table('products')->where('id', $product->id)->update(['paused' => true, 'updated_at' => $product->fresh()->updated_at]);
        $product->fresh()->updatePriceCache();
        $this->assertSame(1, (new ProductListSegments($this->user))->count('paused'));
    }

    /**
     * Another request could rebuild the segments from rows that are not committed
     * yet. So forget() takes effect only after the outermost transaction commits.
     */
    public function test_forget_waits_for_the_transaction_to_commit(): void
    {
        $key = 'product-list-segments-version:'.$this->user->id;
        $before = Cache::get($key);

        DB::transaction(function () use ($key, $before): void {
            DB::transaction(fn () => ProductListSegments::forget($this->user->id));
            $this->assertSame($before, Cache::get($key));
        });

        $this->assertNotSame($before, Cache::get($key));
    }

    public function test_segments_ignore_other_users_products(): void
    {
        $other = User::factory()->create();
        Product::factory()->create(['user_id' => $other->id, 'paused' => true]);

        $this->assertSame(0, (new ProductListSegments($this->user))->count('paused'));
    }

    /**
     * A listing with no price yet has no cache row. The attention filter
     * counts it, as the Needs attention panel does.
     */
    public function test_attention_segment_holds_a_product_with_a_listing_without_any_price(): void
    {
        $product = $this->productWithVerdict('average');
        $cache = $product->price_cache;
        $cache[0]['last_scrape'] = now()->toDateTimeString();
        $product->forceFill(['price_cache' => $cache])->saveQuietly();
        Url::factory()->for($product)->create(['url' => 'https://example.org/never']);

        $this->assertSame([$product->id], (new ProductListSegments($this->user))->ids('attention'));
    }

    public function test_lowest_segment_uses_the_card_numbers(): void
    {
        $make = fn (array $prices): Product => Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), $prices)
            ->create(['user_id' => $this->user->id, 'paused' => false]);

        $make([100.0, 100.0, 130.0]);
        $lowest = $make([100.0, 90.0, 80.0]);

        $this->assertSame([$lowest->id], (new ProductListSegments($this->user))->ids('lowest'));
    }

    /**
     * "Pricey" follows the verdict pill, so the chip and the pill never disagree.
     */
    public function test_pricey_segment_holds_pricey_and_wait_verdicts(): void
    {
        $pricey = $this->productWithVerdict('pricey');
        $wait = $this->productWithVerdict('wait');
        $this->productWithVerdict('average');
        $this->productWithVerdict('great');

        $this->assertEqualsCanonicalizing([$pricey->id, $wait->id], (new ProductListSegments($this->user))->ids('pricey'));
    }
}
