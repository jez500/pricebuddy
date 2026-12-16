<?php

namespace Tests\Feature\View;

use App\Filament\Resources\ProductResource\Widgets\PriceHistoryChart;
use App\Filament\Widgets\NoProductsFound;
use App\Filament\Widgets\ProductStats;
use Tests\TestCase;

/**
 * A lazy widget shows a spinner and a message until it loads.
 */
class WidgetLoadingTest extends TestCase
{
    public function test_a_widget_placeholder_shows_its_message(): void
    {
        $html = app(ProductStats::class)->placeholder()->render();

        $this->assertStringContainsString('pb-widget-loading', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('Hunting for deals…', $html);
        $this->assertStringContainsString('fi-loading-section', $html);
    }

    /**
     * Filament 5 centres the items of `fi-loading-section` in a grid. The section
     * must fill the column, or it shrinks to the width of the message.
     */
    public function test_the_placeholder_section_fills_its_column(): void
    {
        $html = app(ProductStats::class)->placeholder()->render();

        $this->assertMatchesRegularExpression('/<section[^>]*class="[^"]*\bw-full\b[^"]*"/', $html);
    }

    public function test_a_widget_without_its_own_message_uses_the_default(): void
    {
        $this->assertStringContainsString('Loading…', app(NoProductsFound::class)->placeholder()->render());
        $this->assertStringContainsString('Loading the price chart…', app(PriceHistoryChart::class)->placeholder()->render());
    }
}
