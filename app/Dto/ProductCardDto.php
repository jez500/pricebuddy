<?php

namespace App\Dto;

use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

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
        public readonly bool $hasScrapeError,
        public readonly ?string $deltaPercent = null,
        public readonly ?string $sparkline = null,
        public readonly int $failedListingCount = 0,
        public readonly string $meterTone = 'flat',
        public readonly ?string $meterSummary = null,
        public readonly ?string $verdictLabel = null,
    ) {}

    /** @var ?\WeakMap<Product, self> */
    private static ?\WeakMap $cache = null;

    /**
     * Build the card data one time per product model. Table rows render several
     * columns from the same data, so this stops repeated work.
     */
    public static function for(Product $product): self
    {
        self::$cache ??= new \WeakMap;

        return self::$cache[$product] ??= self::fromProduct($product);
    }

    public static function fromProduct(Product $product): self
    {
        $prices = $product->getPriceCache();
        /** @var ?PriceCacheDto $latestPrice */
        $latestPrice = $prices->first();

        $min = (float) $product->getPriceCacheAggregate('min');
        $avg = (float) $product->getPriceCacheAggregate('avg');
        $max = (float) $product->getPriceCacheAggregate('max');
        $current = $latestPrice?->getPrice() ?? 0.0;

        $locale = $latestPrice?->getLocale();
        $currency = $latestPrice?->getCurrency();
        $money = fn (float $value): ?string => $value > 0
            ? CurrencyHelper::toString($value, locale: $locale, iso: $currency)
            : null;

        $lastScrape = $prices
            ->map(fn (PriceCacheDto $price): ?Carbon => $price->getLastScrapeDate())
            ->filter()
            ->max();

        $verdictKey = data_get($product->insights_cache, 'dealScore.verdictKey');
        $lowConfidence = (bool) data_get($product->insights_cache, 'dealScore.lowConfidence', false);
        $priceTone = self::priceTone($current, $avg);

        return new self(
            latestPrice: $latestPrice,
            verdict: data_get($product->insights_cache, 'dealScore.verdict'),
            verdictTone: self::verdictTone($verdictKey, $lowConfidence),
            priceTone: $priceTone,
            deltaText: self::deltaText($current, $avg, $money),
            low: $money($min),
            avg: $money($avg),
            high: $money($max),
            pricePosition: self::meterPosition($current, $min, $max),
            avgPosition: self::meterPosition($avg, $min, $max),
            storeCount: $prices->count(),
            checkedAgo: $lastScrape?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true),
            alertText: self::alertText($product, $money),
            hasScrapeError: ! $product->is_last_scrape_successful,
            deltaPercent: self::deltaPercent($current, $avg),
            sparkline: self::sparklinePath(self::dailyLowest($prices, 90)),
            failedListingCount: $prices->reject(fn (PriceCacheDto $price): bool => $price->isLastScrapeSuccessful())->count(),
            meterTone: self::meterTone(self::verdictTone($verdictKey, $lowConfidence), self::priceTone($current, $avg)),
            meterSummary: self::meterSummary($current, $avg),
            verdictLabel: __(self::verdictLabel(self::verdictTone($verdictKey, $lowConfidence))),
        );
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

    /**
     * The lowest price on each day across all listings, oldest first.
     *
     * @param  Collection<int, PriceCacheDto>  $prices
     * @return array<int, float>
     */
    private static function dailyLowest(Collection $prices, int $days): array
    {
        $since = now()->subDays($days)->toDateString();
        $byDate = [];

        foreach ($prices as $price) {
            foreach ($price->getHistory() as $date => $value) {
                if ((string) $date < $since || (float) $value <= 0) {
                    continue;
                }
                $byDate[$date] = isset($byDate[$date]) ? min($byDate[$date], (float) $value) : (float) $value;
            }
        }

        ksort($byDate);

        return array_values($byDate);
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
     * The colour of the meter dot. It follows the verdict, so the dot and the
     * verdict pill always agree. Without a verdict, it compares the price with
     * the average.
     *
     * @return 'good'|'bad'|'flat'
     */
    public static function meterTone(string $verdictTone, string $priceTone): string
    {
        return match ($verdictTone) {
            'great', 'good' => 'good',
            'pricey', 'wait' => 'bad',
            'fair' => 'flat',
            default => $priceTone,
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
            abs($percent) < 3 => __('About average'),
            $percent < 0 => __(':percent% below average', ['percent' => abs($percent)]),
            default => __(':percent% above average', ['percent' => $percent]),
        };
    }

    /**
     * Teal when the price is below the average, rose when it is above.
     *
     * @return 'good'|'bad'|'flat'
     */
    public static function priceTone(float $current, float $avg): string
    {
        if ($avg <= 0 || $current <= 0 || abs($current - $avg) < 0.01) {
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
            'good' => __(':amount below usual', ['amount' => $money($avg - $current)]),
            'bad' => __(':amount above usual', ['amount' => $money($current - $avg)]),
            default => $avg > 0 ? __('At its usual price') : null,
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
