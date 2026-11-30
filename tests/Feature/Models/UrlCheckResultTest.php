<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use App\Models\Url;
use App\Services\AiConfigHealer;
use App\Services\AiExtractionService;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * Each check records its result on the listing. "Failed its last check" then
 * means the last check failed, not that the newest price is more than a day old.
 */
class UrlCheckResultTest extends TestCase
{
    use RefreshDatabase;

    private const array NO_PRICE = ['price' => null, 'body' => '<html></html>', 'availability' => null];

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::$settings = null;
        Cache::flush();
        Once::flush();

        $this->mock(AiConfigHealer::class, fn ($m) => $m->shouldReceive('heal')->andReturnUsing(fn ($u, $r) => $r));
        $this->mock(AiExtractionService::class, fn ($m) => $m->shouldReceive('extract')->never());
    }

    private function listing(): Url
    {
        return Url::factory()->for(Product::factory())->create();
    }

    public function test_a_failed_check_shows_at_once_even_with_a_recent_price(): void
    {
        $url = $this->listing();
        $url->updatePrice(10);

        $this->assertNull($url->updatePrice(null, self::NO_PRICE));

        $this->assertTrue($url->fresh()->last_check_failed);
        $this->assertFalse($url->product->fresh()->getPriceCache()->first()->isLastScrapeSuccessful());
    }

    public function test_a_successful_check_clears_the_failure(): void
    {
        $url = $this->listing();
        $url->updatePrice(null, self::NO_PRICE);
        $url->updatePrice(12);

        $cache = $url->product->fresh()->getPriceCache()->first();

        $this->assertFalse($url->fresh()->last_check_failed);
        $this->assertTrue($cache->isLastScrapeSuccessful());
        $this->assertNotNull($cache->getLastCheckDate());
    }

    public function test_an_old_price_is_not_a_failure_when_the_last_check_worked(): void
    {
        $url = $this->listing();
        $url->updatePrice(10);
        $url->prices()->update(['created_at' => now()->subDays(3)]);
        $url->product->updatePriceCache();

        $cache = $url->product->fresh()->getPriceCache()->first();

        $this->assertTrue($cache->isLastScrapeSuccessful());
        $this->assertTrue($cache->getLastCheckDate()->greaterThan(now()->subHour()));
    }

    public function test_a_check_result_does_not_change_updated_at(): void
    {
        $url = $this->listing();
        $url->forceFill(['updated_at' => now()->subDay()])->saveQuietly();
        $before = $url->fresh()->updated_at;

        $url->updatePrice(null, self::NO_PRICE);

        $this->assertEquals($before, $url->fresh()->updated_at);
    }

    public function test_a_repeated_failed_check_moves_the_check_time_on(): void
    {
        $url = $this->listing();
        $url->updatePrice(10);
        $this->travel(1)->hours();
        $url->updatePrice(null, self::NO_PRICE);
        $first = $url->product->fresh()->getPriceCache()->first()->getLastCheckDate();

        $this->travel(1)->hours();
        $url->updatePrice(null, self::NO_PRICE);
        $second = $url->product->fresh()->getPriceCache()->first()->getLastCheckDate();

        $this->assertTrue($second->greaterThan($first));
    }
}
