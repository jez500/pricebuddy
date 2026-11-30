<?php

namespace App\Services\Insights;

use App\Dto\Insights\ListingHistory;
use Illuminate\Support\Collection;

class DailyBestSeriesBuilder
{
    /**
     * A price below this fraction of the median price is a bad scrape, such as
     * "$1.00" for a $400 item. A real sale is rarely more than 90% off.
     */
    public const float OUTLIER_LOW_RATIO = 0.1;

    /**
     * A price above this multiple of the median price is a bad scrape.
     */
    public const float OUTLIER_HIGH_RATIO = 10.0;

    /**
     * Fewer prices than this give no reliable median, so nothing is left out.
     */
    private const int OUTLIER_MIN_PRICES = 3;

    /**
     * The lowest price on each day across all listings. Bad scrapes are left out
     * before the lowest price is taken, so that day uses the next best store.
     *
     * The filter compares prices with each other, so it needs comparable prices,
     * such as unit prices. Turn it off for pack prices of different pack sizes.
     * A listing's newest price from today or yesterday is always kept: it is
     * the price the cards show now, so the series and the cards agree on
     * today's price. An older newest price, from a listing whose checks keep
     * failing, is filtered like any other price.
     *
     * @param  Collection<int, ListingHistory>  $listings
     * @return Collection<string, float>
     */
    public function fromListings(Collection $listings, bool $dropOutliers = true): Collection
    {
        $prices = $listings
            ->flatMap(fn (ListingHistory $listing): array => $listing->history->map(fn ($price): float => (float) $price)->values()->all())
            ->filter(fn (float $price): bool => $price > 0);

        $median = $dropOutliers && $prices->count() >= self::OUTLIER_MIN_PRICES ? (float) $prices->median() : 0.0;
        $recentFrom = now()->subDay()->toDateString();
        $daily = [];

        foreach ($listings as $listing) {
            $newestDate = (string) $listing->history->keys()->max();
            $keepNewest = $newestDate >= $recentFrom;

            foreach ($listing->history as $date => $price) {
                $price = (float) $price;
                $isCurrent = $keepNewest && (string) $date === $newestDate;
                if ($price <= 0 || (! $isCurrent && $this->isOutlier($price, $median))) {
                    continue;
                }
                $daily[$date] = isset($daily[$date]) ? min($daily[$date], $price) : $price;
            }
        }

        ksort($daily);

        return collect($daily);
    }

    private function isOutlier(float $price, float $median): bool
    {
        return $median > 0
            && ($price < $median * self::OUTLIER_LOW_RATIO || $price > $median * self::OUTLIER_HIGH_RATIO);
    }
}
