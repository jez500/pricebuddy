<?php

namespace App\Dto;

use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * View data for the Overview tab of the product page: the verdict panel and
 * the "Where to buy" table.
 *
 * @phpstan-type ListingRow array{
 *     store: ?string,
 *     pack: ?string,
 *     unitPrice: string,
 *     packPrice: ?string,
 *     hasVisiblePrice: bool,
 *     delta30: ?string,
 *     delta30Tone: string,
 *     sparkline: ?string,
 *     checkedAgo: ?string,
 *     stale: bool,
 *     url: ?string,
 *     urlId: ?int,
 *     cache: PriceCacheDto,
 * }
 */
class ProductPageDto
{
    /**
     * @param  ?array{price: float, store: ?string, date: string}  $lowestEver
     * @param  ?array{price: string, note: string, position: float, reached: bool}  $target
     * @param  list<ListingRow>  $inStock
     * @param  list<ListingRow>  $outOfStock
     */
    public function __construct(
        public readonly ProductCardDto $card,
        public readonly string $headline,
        public readonly ?string $percentText,
        public readonly ?array $lowestEver,
        public readonly ?string $lowestEverPrice,
        public readonly ?array $target,
        public readonly array $inStock,
        public readonly array $outOfStock,
    ) {}

    public static function fromProduct(Product $product): self
    {
        $card = ProductCardDto::fromProduct($product);
        $prices = $product->getPriceCache();
        $latest = $card->latestPrice;
        $current = $latest?->getPrice() ?? 0.0;
        $money = fn (float $value): string => CurrencyHelper::toString($value, locale: $latest?->getLocale(), iso: $latest?->getCurrency());

        $percent = self::percentOfDaysAbove(self::dailyLowest($prices, 365), $current);
        $percentText = match (true) {
            $percent === null => null,
            $card->priceTone === 'bad' => __('Higher than :percent% of days in the last 12 months', ['percent' => 100 - $percent]),
            default => __('Cheaper than :percent% of days in the last 12 months', ['percent' => $percent]),
        };

        $lowestEver = self::lowestEver($prices);
        $rows = $prices->map(fn (PriceCacheDto $cache): array => self::listingRow($cache, $money));

        return new self(
            card: $card,
            headline: self::headline($card->verdictTone, $latest?->getStoreName()),
            percentText: $percentText,
            lowestEver: $lowestEver,
            lowestEverPrice: $lowestEver ? $money($lowestEver['price']) : null,
            target: self::target($product, $current, $money),
            inStock: $rows->reject(fn (array $row): bool => $row['cache']->isUnavailable())->values()->all(),
            outOfStock: $rows->filter(fn (array $row): bool => $row['cache']->isUnavailable())->values()->all(),
        );
    }

    /**
     * Percentage of days with a price above the given price, or null without enough days.
     *
     * @param  array<int, float|int>  $values
     */
    public static function percentOfDaysAbove(array $values, float $current): ?int
    {
        if (count($values) < 2 || $current <= 0) {
            return null;
        }

        $above = count(array_filter($values, fn (float|int $value): bool => $value > $current));

        return (int) round($above / count($values) * 100);
    }

    /**
     * The lowest price in any listing's history, with its store and date.
     *
     * @param  Collection<int, PriceCacheDto>  $prices
     * @return ?array{price: float, store: ?string, date: string}
     */
    public static function lowestEver(Collection $prices): ?array
    {
        $lowest = null;

        foreach ($prices as $cache) {
            foreach ($cache->getHistory(PHP_INT_MAX) as $date => $value) {
                $value = (float) $value;
                if ($value > 0 && ($lowest === null || $value < $lowest['price'])) {
                    $lowest = ['price' => $value, 'store' => $cache->getStoreName(), 'date' => (string) $date];
                }
            }
        }

        return $lowest;
    }

    private static function headline(string $verdictTone, ?string $store): string
    {
        return match ($verdictTone) {
            'great', 'good' => __('Buy now at :store', ['store' => $store]),
            'fair' => __('A fair price at :store', ['store' => $store]),
            'pricey', 'wait' => __('Consider waiting'),
            default => __('Best price at :store', ['store' => $store]),
        };
    }

    /**
     * @param  callable(float): string  $money
     * @return ?array{price: string, note: string, position: float, reached: bool}
     */
    private static function target(Product $product, float $current, callable $money): ?array
    {
        $target = (float) ($product->notify_price ?? 0);

        if ($target <= 0) {
            return null;
        }

        $reached = $current > 0 && $current <= $target;

        return [
            'price' => $money($target),
            'note' => $reached ? __('Target reached') : __(':amount away', ['amount' => $money($current - $target)]),
            'position' => ProductCardDto::meterPosition(
                $target,
                (float) $product->getPriceCacheAggregate('min'),
                (float) $product->getPriceCacheAggregate('max'),
            ),
            'reached' => $reached,
        ];
    }

    /**
     * @param  callable(float): string  $money
     * @return ListingRow
     */
    private static function listingRow(PriceCacheDto $cache, callable $money): array
    {
        $history = $cache->getHistory(PHP_INT_MAX);
        $since30 = now()->subDays(30)->toDateString();
        $since90 = now()->subDays(90)->toDateString();
        $price = $cache->getPrice();

        // The price on the last recorded day 30 or more days ago.
        $then = $history->filter(fn ($value, $date): bool => (string) $date <= $since30)->last();
        $delta30 = $then ? ProductCardDto::deltaPercent($price, (float) $then) : null;

        $lastScrape = $cache->getLastScrapeDate();
        $packParts = array_filter([
            $cache->getVariant(),
            $cache->hasPriceFactor() ? __(':count :unit', ['count' => $cache->getPriceFactor() + 0, 'unit' => $cache->getUnitOfMeasurePlural()]) : null,
        ]);

        return [
            'store' => $cache->getStoreName(),
            'pack' => $packParts ? implode(' · ', $packParts) : null,
            'unitPrice' => $cache->getUnitPriceFormatted(),
            'packPrice' => $cache->hasPriceFactor() ? $cache->getPriceFormatted() : null,
            'hasVisiblePrice' => $cache->hasVisiblePrice(),
            'delta30' => $delta30,
            'delta30Tone' => $then ? ProductCardDto::priceTone($price, (float) $then) : 'flat',
            'sparkline' => ProductCardDto::sparklinePath(
                $history->filter(fn ($value, $date): bool => (string) $date >= $since90 && (float) $value > 0)->values()->all()
            ),
            'checkedAgo' => $lastScrape?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true),
            'stale' => ! $cache->isLastScrapeSuccessful(),
            'url' => $cache->getUrl(),
            'urlId' => $cache->getUrlId(),
            'cache' => $cache,
        ];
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

        foreach ($prices as $cache) {
            foreach ($cache->getHistory(PHP_INT_MAX) as $date => $value) {
                if ((string) $date < $since || (float) $value <= 0) {
                    continue;
                }
                $byDate[$date] = min($byDate[$date] ?? PHP_FLOAT_MAX, (float) $value);
            }
        }

        ksort($byDate);

        return array_values($byDate);
    }
}
