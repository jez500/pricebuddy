<?php

namespace App\Dto;

use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Insights\ProductInsights;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use WeakMap;

/**
 * View data for one dashboard product card.
 *
 * The card shows the current price on a range meter (low, average, high),
 * a verdict pill, and one-line text that compares the price with the average.
 */
class ProductCardDto
{
    /**
     * @param  'great'|'good'|'fair'|'pricey'|'wait'|'unknown'  $verdictTone
     * @param  'good'|'bad'|'flat'  $priceTone
     * @param  'good'|'bad'|'flat'  $verdictColour
     */
    public function __construct(
        public readonly ?PriceCacheDto $latestPrice,
        public readonly ?string $verdict,
        public readonly string $verdictTone,
        public readonly string $priceTone,
        public readonly ?string $deltaText,
        public readonly ?string $low,
        public readonly ?string $avg,
        public readonly ?string $high,
        public readonly float $pricePosition,
        public readonly float $avgPosition,
        public readonly int $storeCount,
        public readonly ?string $checkedAgo,
        public readonly ?string $alertText,
        public readonly ?string $deltaPercent = null,
        public readonly ?string $sparkline = null,
        public readonly int $failedListingCount = 0,
        public readonly ?string $meterSummary = null,
        public readonly ?string $verdictLabel = null,
        public readonly int $listingCount = 0,
        public readonly bool $isGoodToBuy = false,
        public readonly float $saving = 0.0,
        public readonly bool $isAtLowest = false,
        public readonly string $verdictColour = 'flat',
        public readonly ?string $verdictReason = null,
        public readonly bool $hasRange = false,
        public readonly int $outlierCount = 0,
        public readonly float $rangeLow = 0.0,
        public readonly float $rangeHigh = 0.0,
        public readonly ?string $unusualToday = null,
    ) {}

    /**
     * A price within this percentage of the average is "about average". The
     * summary text and the price tone both use it, so they always agree.
     */
    public const ABOUT_AVERAGE_PERCENT = 3;

    /**
     * A daily price more than 40% below the 5th percentile, or more than 50%
     * above the 95th, is extreme. An extreme price is unusual only when it lasts
     * OUTLIER_MAX_RUN_DAYS days or fewer in a row: a bad reading is a blip, and
     * a real sale lasts. Unusual readings would otherwise stretch the meter
     * until every other price sits in one corner.
     */
    private const OUTLIER_LOW_FACTOR = 0.6;

    private const OUTLIER_HIGH_FACTOR = 1.5;

    /**
     * Fewer daily prices than this give no reliable percentiles, so the meter
     * leaves nothing out.
     */
    private const OUTLIER_MIN_DAYS = 20;

    /**
     * The longest run of extreme days in a row that still counts as unusual.
     */
    private const OUTLIER_MAX_RUN_DAYS = 2;

    /** @var ?WeakMap<Product, self> */
    private static ?WeakMap $cache = null;

    /**
     * Build the card data one time per product model. Table rows render several
     * columns from the same data, so this stops repeated work.
     */
    public static function for(Product $product): self
    {
        self::$cache ??= new WeakMap;

        return self::$cache[$product] ??= self::fromProduct($product);
    }

    /**
     * The card compares the unit price of the cheapest in-stock listing with
     * the insights statistics. Both use the daily best unit price, so the card,
     * the verdict and the Insights tab show the same numbers.
     */
    public static function fromProduct(Product $product): self
    {
        $prices = $product->getPriceCache();
        /** @var ?PriceCacheDto $latestPrice */
        $latestPrice = $prices->first();
        $insights = ProductInsights::for($product);

        // Without currency conversion, listings in different currencies cannot be compared.
        $comparable = $prices->isEmpty() || PriceCacheDto::verdictCurrency($prices) !== null;
        $min = $comparable ? $insights->stats->lowest : 0.0;
        $avg = $comparable ? $insights->stats->average : 0.0;
        $max = $comparable ? $insights->stats->highest : 0.0;
        $current = $latestPrice?->getUnitPrice() ?? 0.0;
        $days = $insights->dailyBest->map(fn ($value): float => (float) $value)->values()->all();
        [$floor, $ceiling] = $product->unusualPriceLimits();
        [$meterMin, $meterMax, $outlierCount] = $comparable ? self::meterRange($days, $min, $max, $current, $floor, $ceiling) : [0.0, 0.0, 0];

        $locale = $latestPrice?->getLocale();
        $currency = $latestPrice?->getCurrency();
        $money = fn (float $value): ?string => $value > 0
            ? CurrencyHelper::toString($value, locale: $locale, iso: $currency)
            : null;

        $lastScrape = $prices
            ->map(fn (PriceCacheDto $price): ?Carbon => $price->getLastCheckDate())
            ->filter()
            ->max();

        // A verdict compares prices, so listings that cannot be compared get none.
        $verdictTone = $comparable ? self::verdictTone($insights->dealScore->verdictKey, $insights->dealScore->lowConfidence) : 'unknown';
        $priceTone = self::priceTone($current, $avg);
        $verdictColour = self::verdictColour($verdictTone);
        $since90 = now()->subDays(90)->toDateString();

        return new self(
            latestPrice: $latestPrice,
            verdict: $comparable ? $insights->dealScore->verdict : null,
            verdictTone: $verdictTone,
            priceTone: $priceTone,
            deltaText: self::deltaText($current, $avg, $money),
            low: $money($meterMin),
            avg: $money($avg),
            high: $money($meterMax),
            pricePosition: self::meterPosition($current, $meterMin, $meterMax),
            avgPosition: self::meterPosition($avg, $meterMin, $meterMax),
            storeCount: $prices->map(fn (PriceCacheDto $price): ?int => $price->getStoreId())->unique()->count(),
            checkedAgo: $lastScrape?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true),
            alertText: self::alertText($product, $money),
            deltaPercent: self::deltaPercent($current, $avg),
            sparkline: self::sparklinePath(
                $insights->dailyBest->filter(fn ($value, $date): bool => (string) $date >= $since90)->values()->all()
            ),
            failedListingCount: $prices->reject(fn (PriceCacheDto $price): bool => $price->isLastScrapeSuccessful())->count(),
            meterSummary: self::meterSummary($current, $avg),
            verdictLabel: __(self::verdictLabel($verdictTone)),
            listingCount: $prices->count(),
            isGoodToBuy: self::isGoodToBuy($verdictTone, $latestPrice),
            saving: $avg > 0 && $current > 0 ? round(max(0.0, $avg - $current), 2) : 0.0,
            isAtLowest: $min > 0 && $current > 0 && $current <= $min,
            verdictColour: $verdictColour,
            verdictReason: self::verdictReason($prices->isNotEmpty(), $comparable, $verdictTone, $verdictColour, $insights->dealScore->isAllTimeLow, $insights->percentile->percentCheaperThan),
            hasRange: $meterMax > $meterMin,
            outlierCount: $outlierCount,
            rangeLow: $meterMin,
            rangeHigh: $meterMax,
            unusualToday: $comparable ? self::unusualToday($days, $current, $floor, $ceiling) : null,
        );
    }

    /**
     * The low and high ends of the meter, and the number of unusual daily prices
     * left out of them. The current price is always inside the range.
     *
     * A floor or a ceiling (the product's price range) replaces the default
     * fence on its side: every day outside it is unusual, and no day inside it is.
     *
     * @param  list<float>  $days
     * @return array{0: float, 1: float, 2: int}
     */
    public static function meterRange(array $days, float $min, float $max, float $current, ?float $floor = null, ?float $ceiling = null): array
    {
        $unusual = self::unusualDays($days, $floor, $ceiling);

        if (! in_array(true, $unusual, true)) {
            return $current > 0 ? [min($min, $current), max($max, $current), 0] : [$min, $max, 0];
        }

        $kept = array_values(array_filter($days, fn (float $value, int $index): bool => ! $unusual[$index], ARRAY_FILTER_USE_BOTH));
        $low = min($kept);
        $high = max($kept);

        if ($current > 0) {
            $low = min($low, $current);
            $high = max($high, $current);
        }

        $outliers = count(array_filter($days, fn (float $value): bool => $value < $low || $value > $high));

        return [$low, $high, $outliers];
    }

    /**
     * Whether today's price is itself unusual: 'low', 'high' or null. It is
     * extreme, and the run of extreme days that ends today is short. A price
     * that has held for several days is real, even when it is a new low.
     *
     * Under the floor or over the ceiling, today's price is unusual however
     * long it has held. Inside them, that side is never unusual.
     *
     * @param  list<float>  $days  daily prices, oldest first
     */
    public static function unusualToday(array $days, float $current, ?float $floor = null, ?float $ceiling = null): ?string
    {
        if ($current > 0 && $floor !== null && $current < $floor) {
            return 'low';
        }

        if ($current > 0 && $ceiling !== null && $current > $ceiling) {
            return 'high';
        }

        $fences = self::outlierFences($days, $floor, $ceiling);
        $side = $fences === null || $current <= 0 ? 0 : self::extremeSide($current, $fences);

        if ($side === 0) {
            return null;
        }

        $run = 0;
        for ($index = count($days) - 1; $index >= 0 && self::extremeSide($days[$index], $fences) === $side; $index--) {
            $run++;
        }

        if ($run > self::OUTLIER_MAX_RUN_DAYS) {
            return null;
        }

        return $side < 0 ? 'low' : 'high';
    }

    /**
     * For each day, whether its price is unusual: extreme, in a run of
     * extreme days on the same side that is OUTLIER_MAX_RUN_DAYS long or shorter.
     * Every day under the floor or over the ceiling is unusual.
     *
     * When every day would be unusual, no day is: the range is wrong for this
     * history, and the meter needs days to show.
     *
     * @param  list<float>  $days  daily prices, oldest first
     * @return list<bool>
     */
    public static function unusualDays(array $days, ?float $floor = null, ?float $ceiling = null): array
    {
        $unusual = self::markUnusualDays($days, $floor, $ceiling);

        return $unusual !== [] && ! in_array(false, $unusual, true) ? array_fill(0, count($days), false) : $unusual;
    }

    /**
     * @param  list<float>  $days  daily prices, oldest first
     * @return list<bool>
     */
    private static function markUnusualDays(array $days, ?float $floor, ?float $ceiling): array
    {
        $count = count($days);
        $unusual = array_map(
            fn (float $value): bool => ($floor !== null && $value < $floor) || ($ceiling !== null && $value > $ceiling),
            $days,
        );
        $fences = self::outlierFences($days, $floor, $ceiling);

        if ($fences === null) {
            return $unusual;
        }

        $sides = array_map(fn (float $value): int => self::extremeSide($value, $fences), $days);

        for ($start = 0; $start < $count; $start = $end + 1) {
            $end = $start;

            if ($sides[$start] === 0) {
                continue;
            }

            while ($end + 1 < $count && $sides[$end + 1] === $sides[$start]) {
                $end++;
            }

            if ($end - $start + 1 <= self::OUTLIER_MAX_RUN_DAYS) {
                for ($index = $start; $index <= $end; $index++) {
                    $unusual[$index] = true;
                }
            }
        }

        return $unusual;
    }

    /**
     * The default prices below and above which a day is extreme, or null
     * without enough days for reliable percentiles. A side with a floor or a
     * ceiling has no default fence, so no day is extreme on that side.
     *
     * @param  list<float>  $days
     * @return ?array{0: float, 1: float}
     */
    private static function outlierFences(array $days, ?float $floor = null, ?float $ceiling = null): ?array
    {
        $count = count($days);

        if ($count < self::OUTLIER_MIN_DAYS || ($floor !== null && $ceiling !== null)) {
            return null;
        }

        $sorted = $days;
        sort($sorted);

        return [
            $floor === null ? $sorted[(int) floor(($count - 1) * 0.05)] * self::OUTLIER_LOW_FACTOR : -INF,
            $ceiling === null ? $sorted[(int) floor(($count - 1) * 0.95)] * self::OUTLIER_HIGH_FACTOR : INF,
        ];
    }

    /**
     * -1 below the low fence, 1 above the high fence, 0 between them.
     *
     * @param  array{0: float, 1: float}  $fences
     */
    private static function extremeSide(float $value, array $fences): int
    {
        return match (true) {
            $value < $fences[0] => -1,
            $value > $fences[1] => 1,
            default => 0,
        };
    }

    /**
     * Why the verdict is what it is, in the verdict's own terms. The percentage
     * is the deal score's input: the share of recorded days priced above today.
     * The card footer shows it, so the words never argue with the pill.
     */
    public static function verdictReason(bool $hasPrices, bool $comparable, string $verdictTone, string $verdictColour, bool $isAllTimeLow, int $percentCheaperThan): ?string
    {
        if (! $hasPrices) {
            return null;
        }

        if (! $comparable) {
            return __('No verdict: mixed currencies');
        }

        if ($verdictTone === 'unknown') {
            return __('Not enough price history yet');
        }

        if ($isAllTimeLow) {
            return __('Lowest price on record');
        }

        if ($verdictColour === 'bad' && $percentCheaperThan === 0) {
            return __('Highest price on record');
        }

        return $verdictColour === 'bad'
            ? __('Cheaper than only :percent% of recorded days', ['percent' => $percentCheaperThan])
            : __('Cheaper than :percent% of recorded days', ['percent' => $percentCheaperThan]);
    }

    /**
     * Whether the product belongs in "Good to buy": a confident great or good
     * verdict, and at least one listing in stock. Every "Good to buy" count and
     * list uses this one rule.
     */
    public static function isGoodToBuy(string $verdictTone, ?PriceCacheDto $latestPrice): bool
    {
        return in_array($verdictTone, ['great', 'good'], true)
            && $latestPrice !== null
            && ! $latestPrice->isUnavailable();
    }

    /**
     * SVG path for a 100x28 sparkline. The highest value is at the top.
     *
     * @param  array<int, float|int>  $values
     */
    public static function sparklinePath(array $values, int $width = 100, int $height = 28, int $pad = 2): ?string
    {
        $values = array_values($values);
        $count = count($values);

        if ($count < 2) {
            return null;
        }

        $min = min($values);
        $max = max($values);
        $points = [];

        foreach ($values as $idx => $value) {
            $x = round($idx / ($count - 1) * $width, 1);
            $y = $max === $min
                ? $height / 2
                : round($pad + ($max - $value) / ($max - $min) * ($height - 2 * $pad), 1);
            $points[] = ($idx === 0 ? 'M' : 'L').self::number($x).' '.self::number($y);
        }

        return implode(' ', $points);
    }

    /**
     * Signed percentage difference between the price and the average, such as "−12%".
     */
    public static function deltaPercent(float $current, float $avg): ?string
    {
        if ($avg <= 0 || $current <= 0) {
            return null;
        }

        $percent = (int) round(($current - $avg) / $avg * 100);

        return match (true) {
            $percent < 0 => '−'.abs($percent).'%',
            $percent > 0 => '+'.$percent.'%',
            default => '0%',
        };
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    /**
     * Position of a value on the low-to-high meter, as a percentage from 0 to 100.
     */
    public static function meterPosition(float $value, float $min, float $max): float
    {
        if ($max <= $min) {
            return 50.0;
        }

        $position = ($value - $min) / ($max - $min) * 100;

        return round(max(0.0, min(100.0, $position)), 1);
    }

    /**
     * The pill tone for a deal-score verdict. A low-confidence verdict is neutral.
     *
     * @return 'great'|'good'|'fair'|'pricey'|'wait'|'unknown'
     */
    public static function verdictTone(?string $verdictKey, bool $lowConfidence = false): string
    {
        if ($lowConfidence) {
            return 'unknown';
        }

        return match ($verdictKey) {
            'great' => 'great',
            'good' => 'good',
            'average' => 'fair',
            'pricey' => 'pricey',
            'wait' => 'wait',
            default => 'unknown',
        };
    }

    /**
     * The colour of a verdict: good for a great or good price, bad for a pricey
     * price or "wait", and flat for a fair price or no verdict. On a card, the
     * pill and the meter dot use this colour, so they always agree.
     *
     * @return 'good'|'bad'|'flat'
     */
    public static function verdictColour(string $verdictTone): string
    {
        return match ($verdictTone) {
            'great', 'good' => 'good',
            'pricey', 'wait' => 'bad',
            default => 'flat',
        };
    }

    /**
     * The short verdict for a badge, such as "Great price". The full verdict
     * sentence is too long for a badge, so it goes in the badge tooltip.
     * The value is untranslated. Pass it through __() before display.
     */
    public static function verdictLabel(string $verdictTone): string
    {
        return match ($verdictTone) {
            'great' => 'Great price',
            'good' => 'Good price',
            'fair' => 'Fair price',
            'pricey' => 'Pricey',
            'wait' => 'Wait',
            default => 'Too early',
        };
    }

    /**
     * The distance from the average in words, such as "41% below average".
     * A price within 3% of the average is "About average".
     */
    public static function meterSummary(float $current, float $avg): ?string
    {
        if ($avg <= 0 || $current <= 0) {
            return null;
        }

        $percent = (int) round(($current - $avg) / $avg * 100);

        return match (true) {
            abs($percent) < self::ABOUT_AVERAGE_PERCENT => __('About average'),
            $percent < 0 => __(':percent% below average', ['percent' => abs($percent)]),
            default => __(':percent% above average', ['percent' => $percent]),
        };
    }

    /**
     * Teal when the price is below the average, rose when it is above, and flat
     * when it is about average. Lists and the Insights tab colour the distance
     * from the average with it. The dashboard card uses verdictColour instead.
     *
     * @return 'good'|'bad'|'flat'
     */
    public static function priceTone(float $current, float $avg): string
    {
        if ($avg <= 0 || $current <= 0 || abs((int) round(($current - $avg) / $avg * 100)) < self::ABOUT_AVERAGE_PERCENT) {
            return 'flat';
        }

        return $current < $avg ? 'good' : 'bad';
    }

    /**
     * @param  callable(float): ?string  $money
     */
    private static function deltaText(float $current, float $avg, callable $money): ?string
    {
        return match (self::priceTone($current, $avg)) {
            'good' => __(':amount below average', ['amount' => $money($avg - $current)]),
            'bad' => __(':amount above average', ['amount' => $money($current - $avg)]),
            default => $avg > 0 ? __('At its average price') : null,
        };
    }

    /**
     * @param  callable(float): ?string  $money
     */
    private static function alertText(Product $product, callable $money): ?string
    {
        if ($product->is_notified_price) {
            return __('Target price hit');
        }

        if (! empty($product->notify_price)) {
            return __('Alert at :price', ['price' => $money((float) $product->notify_price)]);
        }

        if (! empty($product->notify_percent)) {
            return __('Alert at :percent% off', ['percent' => (float) $product->notify_percent]);
        }

        return null;
    }
}
