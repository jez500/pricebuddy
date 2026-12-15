<?php

namespace App\Services\Insights;

use WeakMap;
use App\Dto\Insights\ListingHistory;
use App\Dto\Insights\ProductInsightsData;
use App\Dto\Insights\TargetTrackerData;
use App\Dto\PriceCacheDto;
use App\Models\Product;
use Illuminate\Support\Collection;

class ProductInsights
{
    /**
     * Minimum number of daily price points before the insights are treated as meaningful.
     */
    private const MIN_DATA_POINTS = 2;

    /**
     * Tolerance for treating two prices as equal, to absorb float rounding when deciding
     * whether a price has moved at all.
     */
    private const PRICE_EPSILON = 0.005;

    /**
     * Products without an insights cache get a build. The build is kept for the
     * request until the price cache changes, so a page builds it one time.
     *
     * @var ?WeakMap<Product, array{raw: mixed, data: ProductInsightsData}>
     */
    private static ?WeakMap $built = null;

    public static function for(Product $product): ProductInsightsData
    {
        if (is_array($product->insights_cache) && $product->insights_cache !== []) {
            return ProductInsightsData::fromArray($product->insights_cache);
        }

        self::$built ??= new WeakMap;
        // The target tracker reads the target and the stats read the price range, so a change to either builds the insights again.
        $attributes = $product->getAttributes();
        $raw = [$attributes['price_cache'] ?? null, $attributes['notify_price'] ?? null, $attributes['ignore_price_below'] ?? null, $attributes['ignore_price_above'] ?? null];
        $memo = self::$built[$product] ?? null;

        if ($memo !== null && $memo['raw'] === $raw) {
            return $memo['data'];
        }

        $data = self::build($product);
        self::$built[$product] = ['raw' => $raw, 'data' => $data];

        return $data;
    }

    public static function build(Product $product): ProductInsightsData
    {
        return (new self)->compute($product);
    }

    protected function compute(Product $product): ProductInsightsData
    {
        $listings = (new ListingHistoriesBuilder)->build($product);
        $series = (new DailyBestSeriesBuilder)->fromListings($listings);
        $current = $this->currentPrice($product, $series);

        // The store of today's price, from the same price cache row as the price.
        $bestStore = $product->getPriceCache()->first()?->getStoreName() ?? $this->selectBestListing($listings)?->storeName;

        $stats = (new PriceStatsCalculator)->calculate($this->insidePriceRange($product, $series), $listings, $current);
        $percentile = (new PercentileCalculator)->calculate($series, $current);
        $dealScore = (new DealScoreCalculator)->calculate(
            $percentile->beatFraction,
            $current,
            $stats->lowest,
            $series->count(),
            $this->hasPriceVariation($series),
            $this->beatsOtherListings($listings),
        );
        $distribution = (new DistributionCalculator)->calculate($series, $current);
        $dropEvents = (new DropEventCalculator)->calculate($listings);
        $storeShowdown = (new StoreShowdownCalculator)->calculate($listings);
        $seasonality = (new SeasonalityCalculator)->calculate($series);
        $availability = (new AvailabilityCalculator)->calculate($listings);
        $targetTracker = $this->targetTracker($product);

        return new ProductInsightsData(
            dailyBest: $series,
            bestPrice: $current,
            bestStore: $bestStore,
            stats: $stats,
            percentile: $percentile,
            dealScore: $dealScore,
            distribution: $distribution,
            dropEvents: $dropEvents,
            storeShowdown: $storeShowdown,
            seasonality: $seasonality,
            availability: $availability,
            targetTracker: $targetTracker,
            hasEnoughData: $series->count() >= self::MIN_DATA_POINTS,
        );
    }

    /**
     * The daily best prices inside the product's price range. The 12-month
     * low, high and average leave out the prices that the range rejects. The
     * meter still sees them, so it can count them as unusual.
     *
     * @param  Collection<string, float>  $series
     * @return Collection<string, float>
     */
    protected function insidePriceRange(Product $product, Collection $series): Collection
    {
        [$floor, $ceiling] = $product->unusualPriceLimits();

        if ($floor === null && $ceiling === null) {
            return $series;
        }

        $inside = $series->filter(fn ($value): bool => ($floor === null || (float) $value >= $floor) && ($ceiling === null || (float) $value <= $ceiling));

        // With every day outside the range, the stats keep all of them, so the tiles are not empty.
        return $inside->isEmpty() ? $series : $inside;
    }

    /**
     * Today's price is the price the cards show: the unit price of the cheapest
     * in-stock listing, or of the cheapest listing when none is in stock. The
     * daily best can come from a listing that is out of stock today, so it is
     * used only when there is no price cache.
     *
     * @param  Collection<string, float>  $series
     */
    protected function currentPrice(Product $product, Collection $series): float
    {
        $cached = (float) ($product->getPriceCache()->first()?->getUnitPrice() ?? 0.0);

        if ($cached > 0) {
            return $cached;
        }

        return $series->isEmpty() ? 0.0 : (float) $series->last();
    }

    /**
     * Progress towards the alert target. A price alert compares the target with
     * the price the store charges, not the unit price, so the tracker reads the
     * daily best of that price. It loads that history only when a target is set.
     * "Now" is the lowest in-stock price, as on the Overview and the card.
     */
    protected function targetTracker(Product $product): ?TargetTrackerData
    {
        $target = $product->notify_price !== null ? (float) $product->notify_price : null;

        if ($target === null || $target <= 0) {
            return null;
        }

        // One target cannot be compared with prices in two currencies.
        $prices = $product->getPriceCache();
        if ($prices->isNotEmpty() && PriceCacheDto::verdictCurrency($prices) === null) {
            return null;
        }

        // Pack prices of different pack sizes are not comparable, so the outlier
        // filter is off. The alert also checks every pack price as it is.
        $series = (new DailyBestSeriesBuilder)->fromListings((new ListingHistoriesBuilder)->build($product, 'price'), dropOutliers: false);

        // "Now" is the price the alert checks today: the lowest in-stock price.
        // With no listing in stock there is no current price (0). Only a product
        // without a price cache uses the newest daily best.
        $current = $product->getPriceCache()->isEmpty()
            ? ($series->isEmpty() ? 0.0 : (float) $series->last())
            : ($product->cheapestInStockListing()?->getPrice() ?? 0.0);

        return (new TargetTrackerCalculator)->calculate($series, $current, $target);
    }

    /**
     * Whether the daily-best price has ever actually moved. A single reading, or a run of
     * identical ones, gives the deal score nothing to compare today against.
     *
     * @param  Collection<string, float>  $series
     */
    protected function hasPriceVariation(Collection $series): bool
    {
        return $series->count() >= 2
            && ((float) $series->max() - (float) $series->min()) > self::PRICE_EPSILON;
    }

    /**
     * Whether the cheapest listing is strictly cheaper than every other listing on the
     * product right now. Not history, but real evidence: it is the best place to buy this
     * today. Mirrors the daily-best series in ignoring availability, so the comparison is
     * against the same prices the rest of the insights are built from.
     *
     * @param  Collection<int, ListingHistory>  $listings
     */
    protected function beatsOtherListings(Collection $listings): bool
    {
        $currents = $listings
            ->map(fn (ListingHistory $l): float => $l->history->isEmpty() ? 0.0 : (float) $l->history->last())
            ->filter(fn (float $price): bool => $price > 0)
            ->sort()
            ->values();

        return $currents->count() >= 2
            && ($currents->get(1) - $currents->get(0)) > self::PRICE_EPSILON;
    }

    /**
     * The cheapest currently-available listing, falling back to the first listing when none
     * are available. Listings with no history sort last via an INF sentinel.
     *
     * @param  Collection<int, ListingHistory>  $listings
     */
    protected function selectBestListing(Collection $listings): ?ListingHistory
    {
        // On a tie the oldest listing wins, as in the product's price cache, so the
        // Overview and Insights tabs name the same store.
        return $listings
            ->sort(fn (ListingHistory $a, ListingHistory $b): int => (self::latestPrice($a) <=> self::latestPrice($b)) ?: ((int) $a->urlId <=> (int) $b->urlId))
            ->first(fn (ListingHistory $l): bool => ! $l->availability->isUnavailable())
            ?? $listings->first();
    }

    private static function latestPrice(ListingHistory $listing): float
    {
        return $listing->history->isEmpty() ? INF : (float) $listing->history->last();
    }
}
