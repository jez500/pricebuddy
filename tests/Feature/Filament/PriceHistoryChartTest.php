<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource\Widgets\PriceHistoryChart;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable;
use App\Models\Product;
use App\Models\User;
use App\Services\Helpers\ColorHelper;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PriceHistoryChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_chart_includes_a_best_price_dataset(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create();

        Livewire::test(PriceHistoryChart::class, ['record' => $product])
            ->assertSee('Best price');
    }

    public function test_chart_includes_target_line_when_notify_price_is_set(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create(['notify_price' => 45.00]);

        Livewire::test(PriceHistoryChart::class, ['record' => $product])
            ->assertSee('Your target');
    }

    public function test_chart_redraws_when_price_history_is_updated(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create();

        $chart = Livewire::test(PriceHistoryChart::class, ['record' => $product]);

        $product->prices()->oldest('prices.created_at')->first()->delete();

        $chart->dispatch(PriceHistoryTable::UPDATED_EVENT)
            ->assertDispatched('updateChartData');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function datasetsByLabel(Product $product): array
    {
        $chart = Livewire::test(PriceHistoryChart::class, ['record' => $product])->instance();

        // getData() is protected, so call it from inside the widget.
        $data = (fn (): array => $this->getData())->call($chart);

        return collect($data['datasets'])->keyBy('label')->all();
    }

    public function test_chart_colours_follow_the_colour_meanings(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create(['notify_price' => 45.00]);

        $datasets = $this->datasetsByLabel($product);

        // The target is a user alert, so it is violet. The first store is blue, not the brand teal.
        $this->assertSame(ColorHelper::rgba(Color::Violet[600], 0.9), $datasets['Your target']['borderColor']);
        $this->assertSame(ColorHelper::rgba(Color::Blue[500], 0.9), array_values($datasets)[0]['borderColor']);
    }

    /**
     * Filament 5 shades are oklch() colours. Each dataset colour must be a valid
     * rgba() colour, not an oklch() colour inside rgba().
     */
    public function test_chart_colours_are_valid_rgba_colours(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 55, 50])
            ->create(['notify_price' => 45.00]);

        foreach ($this->datasetsByLabel($product) as $label => $dataset) {
            foreach (['borderColor', 'backgroundColor'] as $key) {
                $this->assertMatchesRegularExpression(
                    '/^rgba\(\d{1,3}, \d{1,3}, \d{1,3}, [\d.]+\)$/',
                    $dataset[$key],
                    "{$label} {$key}",
                );
            }
        }
    }

    public function test_chart_includes_a_dashed_average_line(): void
    {
        // Two stores on the same two days. The daily best is 60 then 50, so the
        // average is 55. An average of every reading would be 75.
        $product = Product::factory()
            ->addUrlWithPrices('https://example-a.com/p', [60, 50])
            ->addUrlWithPrices('https://example-b.com/p', [100, 90])
            ->create();

        $datasets = $this->datasetsByLabel($product);

        $this->assertArrayHasKey('Average', $datasets);
        $this->assertSame([5, 5], $datasets['Average']['borderDash']);
        $this->assertEquals(55.0, $datasets['Average']['data'][0]);
    }
}
