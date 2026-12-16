<?php

namespace App\Services\Insights;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Models\Price;
use App\Models\Product;
use App\Services\CurrencyConverter;
use Illuminate\Support\Carbon;
use WeakMap;

/**
 * The days and price records that the meter leaves out as unusual.
 *
 * The meter works with the daily best unit price. A day is unusual when the
 * meter's check marks it: the price range, or the default fences. The records are
 * the prices behind those days: the last price of the day of each listing, when it
 * is on the unusual side.
 */
class UnusualPrices
{
    /** Prices within half a cent are equal. */
    private const float EPSILON = 0.005;

    /** @var ?WeakMap<Product, self> */
    private static ?WeakMap $cache = null;

    /** @var array<int, int>|null */
    private ?array $priceIds = null;

    /** @var array{dates: array<string, 'low'|'high'>, low: float, high: float}|null */
    private ?array $classified = null;

    public function __construct(protected Product $product) {}

    /**
     * One instance per product model, so a page that asks several times runs the query once.
     */
    public static function for(Product $product): self
    {
        self::$cache ??= new WeakMap;

        return self::$cache[$product] ??= new self($product);
    }

    /**
     * Drop the cached result for a product, for example after a price record is deleted.
     */
    public static function forget(Product $product): void
    {
        unset(self::$cache[$product]);
    }

    public function exists(): bool
    {
        return $this->dates() !== [];
    }

    /**
     * Each unusual day, and whether its price was unusually low or high.
     *
     * The days come from the same check as the meter. The meter keeps today's
     * price in its range even when it is unusual, but today's day is still here.
     *
     * @return array<string, 'low'|'high'>
     */
    public function dates(): array
    {
        return $this->classify()['dates'];
    }

    /**
     * The ids of the price records behind the unusual days.
     *
     * @return array<int, int>
     */
    public function priceIds(): array
    {
        return $this->priceIds ??= $this->findPriceIds();
    }

    /**
     * @return array<int, int>
     */
    private function findPriceIds(): array
    {
        $dates = $this->dates();

        if ($dates === []) {
            return [];
        }

        ['low' => $low, 'high' => $high] = $this->classify();
        $converter = CurrencyConverter::new();

        return Price::query()
            ->whereIn('url_id', $this->product->urls()->select('id'))
            ->where('price', '>', 0)
            ->where('created_at', '>=', Carbon::parse(min(array_keys($dates)))->startOfDay())
            ->where('created_at', '<', Carbon::parse(max(array_keys($dates)))->addDay()->startOfDay())
            ->with('store')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Price $price): bool => isset($dates[$price->created_at->toDateString()]))
            // The series uses the last price of the day of each listing.
            ->groupBy(fn (Price $price): string => $price->url_id.'|'.$price->created_at->toDateString())
            ->map(fn ($day): Price => $day->last())
            ->filter(function (Price $price) use ($dates, $low, $high, $converter): bool {
                $value = $converter->convertPrice($price, 'unit_price');

                return $dates[$price->created_at->toDateString()] === 'low'
                    ? $value < $low - self::EPSILON
                    : $value > $high + self::EPSILON;
            })
            ->map(fn (Price $price): int => (int) $price->getKey())
            ->values()
            ->all();
    }

    /**
     * The unusual days, and the prices that mark a record as unusual: under
     * the floor or the lowest usual day, or over the ceiling or the highest usual day.
     *
     * @return array{dates: array<string, 'low'|'high'>, low: float, high: float}
     */
    private function classify(): array
    {
        if ($this->classified !== null) {
            return $this->classified;
        }

        $none = ['dates' => [], 'low' => 0.0, 'high' => 0.0];
        $prices = $this->product->getPriceCache();

        // Without one currency the daily prices cannot be compared, as on the card.
        if ($prices->isNotEmpty() && PriceCacheDto::verdictCurrency($prices) === null) {
            return $this->classified = $none;
        }

        $series = ProductInsights::for($this->product)->dailyBest->map(fn ($value): float => (float) $value);
        $days = $series->values()->all();
        [$floor, $ceiling] = $this->product->unusualPriceLimits();
        $unusual = ProductCardDto::unusualDays($days, $floor, $ceiling);
        $usual = array_values(array_filter($days, fn (float $value, int $index): bool => ! $unusual[$index], ARRAY_FILTER_USE_BOTH));

        if ($usual === [] || count($usual) === count($days)) {
            return $this->classified = $none;
        }

        $low = $floor ?? min($usual);
        $high = $ceiling ?? max($usual);
        $dates = [];

        foreach ($series->keys()->values() as $index => $date) {
            if ($unusual[$index]) {
                $dates[(string) $date] = $days[$index] < min($usual) ? 'low' : 'high';
            }
        }

        return $this->classified = ['dates' => $dates, 'low' => $low, 'high' => $high];
    }
}
