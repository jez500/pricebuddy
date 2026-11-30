<?php

namespace Tests\Feature\Models;

use App\Dto\ProductPageDto;
use App\Enums\Statuses;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Services\Dashboard\DashboardSections;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A listing that missed a whole scheduled check is overdue. That points to a
 * stopped scheduler or queue worker, which a failed check cannot show.
 */
class CheckOverdueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::$settings = null;
        SettingsHelper::setSetting('scrape_schedule', '0 6 * * *');
        $this->user = User::factory()->create();
        $this->travelTo(now()->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;

        parent::tearDown();
    }

    /**
     * A product with one listing, checked (and recorded) at the given time.
     */
    private function checkedAt(\DateTimeInterface $time, array $attributes = []): Product
    {
        $url = Url::factory()->for(Product::factory()->for($this->user)->state(array_merge(['status' => Statuses::Published, 'paused' => false], $attributes)))->create();

        $this->travelTo($time);
        $url->updatePrice(10);
        $this->travelBack();
        $this->travelTo(now()->setTime(12, 0));

        return $url->product->fresh();
    }

    public function test_a_listing_checked_at_the_last_run_is_not_overdue(): void
    {
        $product = $this->checkedAt(now()->setTime(6, 30));

        $this->assertFalse($product->getPriceCache()->first()->isOverdue());
    }

    public function test_a_listing_that_missed_a_whole_run_is_overdue(): void
    {
        $product = $this->checkedAt(now()->subDays(3)->setTime(6, 30));

        $this->assertTrue($product->getPriceCache()->first()->isOverdue());
        $this->assertSame(1, (new DashboardSections($this->user))->overdueListingCount());
        $this->assertTrue(ProductPageDto::fromProduct($product)->inStock[0]['stale']);
    }

    public function test_a_paused_product_is_never_overdue(): void
    {
        $product = $this->checkedAt(now()->subDays(3), ['paused' => true]);

        $this->assertFalse($product->getPriceCache()->first()->isOverdue());
    }

    public function test_a_custom_interval_sets_its_own_limit(): void
    {
        $recent = $this->checkedAt(now()->subHours(2), ['refresh_interval' => 3600]);
        $late = $this->checkedAt(now()->subHours(4), ['refresh_interval' => 3600]);

        $this->assertFalse($recent->getPriceCache()->first()->isOverdue());
        $this->assertTrue($late->getPriceCache()->first()->isOverdue());
    }

    public function test_a_listing_without_a_recorded_check_is_never_overdue(): void
    {
        $product = Product::factory()
            ->for($this->user)
            ->addUrlWithPrices('https://example.com/old', [10, 12])
            ->create(['status' => Statuses::Published, 'paused' => false]);

        $this->travelTo(now()->addDays(10));

        $this->assertFalse($product->fresh()->getPriceCache()->first()->isOverdue());
    }

    public function test_the_sidebar_warns_about_missed_checks(): void
    {
        $html = (string) $this->view('components.sidebar-footer', [
            'content' => 'test',
            'failedListingCount' => 0,
            'overdueListingCount' => 3,
            'reviewUrl' => '/review',
            'statusUrl' => '/status',
        ]);

        $this->assertStringContainsString('3 listings missed their scheduled check', $html);
        $this->assertStringContainsString('href="/status"', $html);
    }
}
