<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Models\Url;
use App\Providers\Filament\AdminPanelProvider;
use App\Services\Helpers\ColorHelper;
use Filament\Support\Colors\Color;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @property Product $record
 */
class PriceHistoryChart extends ChartWidget
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading the price chart…');
    }

    /**
     * Store line colours. They avoid teal (brand and good price), green, rose (bad price),
     * violet (alerts) and amber (system health), so each colour keeps one meaning.
     */
    const CHART_COLORS = [
        Color::Blue,
        Color::Orange,
        Color::Cyan,
        Color::Fuchsia,
        Color::Indigo,
        Color::Lime,
        Color::Sky,
        Color::Stone,
    ];

    public Model|Product|null $record = null;

    protected ?string $maxHeight = '300px';

    protected ?string $heading = 'Price by store';

    public function getHeading(): string|Htmlable|null
    {
        return __($this->heading);
    }

    protected ?string $pollingInterval = null;

    /**
     * Redraw the chart when prices are deleted in the "History" tab.
     *
     * @var array<string, string>
     */
    protected $listeners = [
        PriceHistoryTable::UPDATED_EVENT => 'updateChartData',
    ];

    public ?string $filter = 'unit_price';

    protected function getFilters(): ?array
    {
        return [
            'unit_price' => __('Unit Price'),
            'retail_price' => __('Retail Price'),
        ];
    }

    protected function getData(): array
    {
        $showUnitPrice = $this->filter === 'unit_price';
        $history = $this->record->getPriceHistoryCached($showUnitPrice ? 'unit_price' : 'price');

        $datasets = [];

        $urlIds = $history->keys()->sort()->values()->all();
        $urls = Url::findMany($urlIds)->sortBy('id')->values();

        foreach ($urls as $url) {
            $data = $history->get($url->id);
            $color = self::storeColor($url->id, $urlIds);

            $datasets[] = [
                'label' => $url->store?->name,
                'data' => $data,
                'backgroundColor' => 'rgba('.$color.', 0.4)',
                'borderColor' => 'rgba('.$color.', 0.9)',
                // Store lines are not filled. Filled areas stack and hide the
                // best-price and average lines.
                'fill' => false,
                'tension' => 0.2,
            ];
        }

        $labels = $this->getLabels($history);

        // Daily best = lowest price across all stores per day, using the SAME
        // column ($history respects the unit/retail filter) so the line stays
        // consistent with the per-store datasets.
        $bestByDate = [];
        foreach ($history as $urlHistory) {
            foreach ($urlHistory as $date => $price) {
                if ($price <= 0) {
                    continue;
                }
                $bestByDate[$date] = isset($bestByDate[$date]) ? min($bestByDate[$date], $price) : $price;
            }
        }

        $datasets[] = [
            'label' => __('Best price'),
            'data' => collect($labels)->map(fn (string $date) => $bestByDate[$date] ?? null)->all(),
            'borderColor' => ColorHelper::rgba(AdminPanelProvider::PRIMARY_COLOR[600], 1),
            'backgroundColor' => ColorHelper::rgba(AdminPanelProvider::PRIMARY_COLOR[600], 0),
            'borderWidth' => 3,
            'tension' => 0.2,
            'fill' => false,
            'spanGaps' => true,
        ];

        // Flat average line, from the same prices as the best-price line.
        $bestPrices = array_filter($bestByDate, fn ($price): bool => $price !== null && $price > 0);
        if ($bestPrices !== []) {
            $datasets[] = [
                'label' => __('Average'),
                'data' => array_fill(0, count($labels), round(array_sum($bestPrices) / count($bestPrices), 2)),
                'borderColor' => ColorHelper::rgba(Color::Zinc[400], 0.9),
                'backgroundColor' => 'rgba(0, 0, 0, 0)',
                'borderWidth' => 1,
                'borderDash' => [5, 5],
                'pointRadius' => 0,
                'fill' => false,
            ];
        }

        // Flat target line when a notify price is configured. Alerts are violet.
        if ($this->record->notify_price !== null) {
            $target = (float) $this->record->notify_price;
            $datasets[] = [
                'label' => __('Your target'),
                'data' => array_fill(0, count($labels), $target),
                'borderColor' => ColorHelper::rgba(Color::Violet[600], 0.9),
                'backgroundColor' => 'rgba(0, 0, 0, 0)',
                'borderWidth' => 1,
                'borderDash' => [5, 5],
                'pointRadius' => 0,
                'fill' => false,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => [
                    'type' => 'timeseries',
                    'ticks' => [
                        'stepSize' => 5,
                    ],
                    'time' => [
                        'unit' => 'day',
                    ],
                ],
                'y' => [
                    'type' => 'linear',
                    'ticks' => [
                        'count' => 5,
                    ],
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getLabels(Collection $history): array
    {
        return $history->map(fn ($prices) => $prices->keys())
            ->flatten()
            ->unique()
            ->sort()
            ->values()
            ->toArray();
    }

    /**
     * The line colour of one listing, as "r, g, b". Colours follow the listing
     * id, so a store keeps its colour on every Insights card.
     *
     * @param  list<int>  $urlIds  the ids of every listing in the chart
     */
    public static function storeColor(int $urlId, array $urlIds): string
    {
        $sorted = $urlIds;
        sort($sorted);
        $index = array_search($urlId, $sorted, true);

        return ColorHelper::rgbChannels($index !== false && isset(self::CHART_COLORS[$index])
            ? self::CHART_COLORS[$index][500]
            : Color::Gray[500]);
    }
}
