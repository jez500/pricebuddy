<?php

namespace Tests\Feature\View;

use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatBarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::$settings = null;
        SettingsHelper::setSetting('default_locale_settings', ['locale' => 'en', 'currency' => 'USD']);
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;

        parent::tearDown();
    }

    private function renderStatBar(array $overrides = []): string
    {
        $stats = array_merge([
            'tracked' => 10,
            'atLowest' => 2,
            'belowAverage' => 3,
            'outOfStock' => 1,
            'potentialSavings' => '€123.45',
        ], $overrides);

        return (string) $this->view('filament.widgets.dashboard.stat-bar', ['stats' => $stats]);
    }

    public function test_potential_savings_shows_the_amount_in_the_product_currency(): void
    {
        // DashboardSections formats the amount in the currency of the products.
        $html = $this->renderStatBar();

        $this->assertStringContainsString('€123.45', $html);
    }

    public function test_potential_savings_shows_a_dash_when_currencies_are_mixed(): void
    {
        $html = $this->renderStatBar(['potentialSavings' => null]);

        $this->assertStringContainsString('—', $html);
        $this->assertStringContainsString('more than one currency', $html);
        $this->assertStringNotContainsString('0.00', $html);
    }

    public function test_the_lowest_count_uses_the_12_month_label(): void
    {
        $html = $this->renderStatBar();

        $this->assertStringContainsString('At 12-month low', $html);
        $this->assertStringNotContainsString('All-time low', $html);
    }
}
