<?php

namespace Tests\Unit\Services;

use App\Models\Store;
use App\Services\ExtractionBudget;
use App\Services\MetaExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaExtractionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_override_nested_cookies_are_promoted_to_the_store_model(): void
    {
        Store::factory()->create([
            'domains' => [
                ['domain' => 'example.com'],
            ],
        ]);

        $service = new class extends MetaExtractionService
        {
            public function resolveStoreForTest(string $url, array $storeOverride = []): ?Store
            {
                return $this->resolveStore($url, $storeOverride);
            }
        };

        $store = $service->resolveStoreForTest('https://example.com/product', [
            'settings' => [
                'cookies' => 'sessionid=abc123',
                'scraper_service' => 'http',
            ],
        ]);

        $this->assertInstanceOf(Store::class, $store);
        $this->assertSame('sessionid=abc123', $store->cookies);
    }

    /**
     * The scrape can use the whole budget, not a fixed 10 seconds (issue #280).
     */
    public function test_the_scrape_timeout_is_the_budget_when_healing_is_off(): void
    {
        $service = $this->timeoutService(budgetSeconds: 25, healFloorSeconds: 5);

        $this->assertEqualsWithDelta(25, $service->scrapeTimeoutForTest(new ExtractionBudget(25), heal: false), 1);
    }

    /**
     * With healing on, the scrape leaves the heal floor for the AI agent.
     */
    public function test_the_scrape_timeout_leaves_the_heal_floor_when_healing_is_on(): void
    {
        $service = $this->timeoutService(budgetSeconds: 25, healFloorSeconds: 5);

        $this->assertEqualsWithDelta(20, $service->scrapeTimeoutForTest(new ExtractionBudget(25), heal: true), 1);
    }

    public function test_an_explicit_timeout_caps_the_scrape(): void
    {
        $service = $this->timeoutService(budgetSeconds: 25, healFloorSeconds: 5, timeout: 8);

        $this->assertSame(8, $service->scrapeTimeoutForTest(new ExtractionBudget(25), heal: false));
    }

    /**
     * When the budget is too small to heal, healing cannot start, so the scrape gets the whole budget.
     */
    public function test_the_scrape_gets_the_budget_when_healing_cannot_start(): void
    {
        $service = $this->timeoutService(budgetSeconds: 5, healFloorSeconds: 5);

        $this->assertEqualsWithDelta(5, $service->scrapeTimeoutForTest(new ExtractionBudget(5), heal: true), 1);
    }

    public function test_the_scrape_timeout_is_at_least_one_second(): void
    {
        $service = $this->timeoutService(budgetSeconds: 0, healFloorSeconds: 5);

        $this->assertSame(1, $service->scrapeTimeoutForTest(new ExtractionBudget(0), heal: true));
    }

    protected function timeoutService(int $budgetSeconds, int $healFloorSeconds, ?int $timeout = null): MetaExtractionService
    {
        return new class($timeout, $budgetSeconds, $healFloorSeconds) extends MetaExtractionService
        {
            public function scrapeTimeoutForTest(ExtractionBudget $budget, bool $heal): int
            {
                return $this->scrapeTimeout($budget, $heal);
            }
        };
    }
}
