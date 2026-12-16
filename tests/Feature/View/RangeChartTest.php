<?php

namespace Tests\Feature\View;

use App\Models\Product;
use App\View\Components\RangeChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RangeChartTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Filament 5 shades are oklch() colours. Each dataset colour must be a valid
     * rgba() colour, not an oklch() colour inside rgba().
     */
    public function test_dataset_colours_are_valid_rgba_colours(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create();

        $chart = new RangeChart($product);

        $this->assertCount(3, $chart->cachedDatasets['datasets']);

        foreach ($chart->cachedDatasets['datasets'] as $dataset) {
            foreach (['borderColor', 'backgroundColor'] as $key) {
                $this->assertMatchesRegularExpression(
                    '/^rgba\(\d{1,3}, \d{1,3}, \d{1,3}, [\d.]+\)$/',
                    $dataset[$key],
                    "{$dataset['label']} {$key}",
                );
            }
        }
    }
}
