<?php

namespace Tests\Feature\Services;

use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Services\ProductListSegments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductListSegmentsTest extends TestCase
{
    use RefreshDatabase;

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

        $product->forceFill(['insights_cache' => ['dealScore' => [
            'score' => 5.0, 'verdictKey' => $verdictKey, 'verdict' => $verdictKey,
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ]]])->saveQuietly();

        return $product->fresh();
    }

    public function test_good_segment_holds_great_and_good_verdicts(): void
    {
        $great = $this->productWithVerdict('great');
        $good = $this->productWithVerdict('good');
        $this->productWithVerdict('pricey');

        $ids = (new ProductListSegments($this->user))->ids('good');

        $this->assertEqualsCanonicalizing([$great->id, $good->id], $ids);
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
}
