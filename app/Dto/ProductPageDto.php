<?php

namespace App\Dto;

use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Insights\DailyBestSeriesBuilder;
use App\Services\Insights\ListingHistoriesBuilder;
use App\Services\Insights\ProductInsights;
use Carbon\CarbonInterface;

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
 *     currency: string,
 *     cache: PriceCacheDto,
 * }
 */
class ProductPageDto
{
    /**
     * @param  ?array{price: float, store: ?string, date: string}  $lowestEver
     * @param  ?array{price: string, note: string, position: ?float, reached: bool}  $target
     * @param  list<ListingRow>  $inStock
     * @param  list<ListingRow>  $outOfStock
     */
    public function __construct(
        public readonly ProductCardDto $card,
        public readonly string $headline,
        public readonly ?array $lowestEver,
        public readonly ?string $lowestEverPrice,
        public readonly ?array $target,
        public readonly array $inStock,
        public readonly array $outOfStock,
        public readonly bool $lowestIsUnusual = false,
        public readonly bool $mixedCurrencies = false,
        public readonly ?string $verdictCurrency = null,
    ) {}

    /**
     * Whether a row shows its currency code: when the listings are not ranked,
     * or when the row is in another currency than the verdict.
     *
     * @param  ListingRow  $row
     */
    public function showsCurrency(array $row): bool
    {
        return $this->mixedCurrencies || ($this->verdictCurrency !== null && $row['currency'] !== $this->verdictCurrency);
    }

    public static function fromProduct(Product $product): self
    {
        $card = ProductCardDto::fromProduct($product);
        $prices = $product->getPriceCache();
        $insights = ProductInsights::for($product);
        $latest = $card->latestPrice;
        $money = fn (float $value): string => CurrencyHelper::toString($value, locale: $latest?->getLocale(), iso: $latest?->getCurrency());

        $stats = $insights->stats;
        $lowestEver = $card->low && $stats->lowestDate
            ? ['price' => $stats->lowest, 'store' => $stats->lowestStore, 'date' => $stats->lowestDate]
            : null;
        $rows = $prices->map(fn (PriceCacheDto $cache): array => self::listingRow($cache, $money));

        // Without currency conversion, listings in different currencies are not
        // ranked. Out-of-stock listings in another currency do not count.
        $verdictCurrency = PriceCacheDto::verdictCurrency($prices);
        $mixedCurrencies = $prices->isNotEmpty() && $verdictCurrency === null;

        return new self(
            card: $card,
            headline: self::headline($card->verdictTone, $latest?->getStoreName(), $mixedCurrencies),
            lowestEver: $lowestEver,
            lowestEverPrice: $lowestEver ? $money($lowestEver['price']) : null,
            // The marker uses the meter's range, which leaves out unusual days.
            target: self::target($product, $money, $card->low ? $card->rangeLow : 0.0, $card->low ? $card->rangeHigh : 0.0),
            inStock: $rows->reject(fn (array $row): bool => $row['cache']->isUnavailable())->values()->all(),
            outOfStock: $rows->filter(fn (array $row): bool => $row['cache']->isUnavailable())->values()->all(),
            // The meter leaves out unusual readings. When the lowest one is among them, the tile says so.
            lowestIsUnusual: $lowestEver !== null && $card->outlierCount > 0 && $stats->lowest < $card->rangeLow - 0.005,
            mixedCurrencies: $mixedCurrencies,
            verdictCurrency: $verdictCurrency,
        );
    }

    /**
     * The prices that a target price compares with, for the Alerts tab: the
     * cheapest in-stock pack price today and the 12-month low. Alerts use the
     * price you pay, so both are pack prices. The low leaves out unusual
     * readings, as the price meter does.
     */
    public static function alertPriceContext(Product $product): ?string
    {
        $prices = $product->getPriceCache();

        if ($prices->isEmpty()) {
            return null;
        }

        $cheapest = $product->cheapestInStockListing();
        $format = $cheapest ?? $prices->first();
        $money = fn (float $value): string => CurrencyHelper::toString($value, locale: $format->getLocale(), iso: $format->getCurrency());

        $since = now()->subYear()->toDateString();
        $days = (new DailyBestSeriesBuilder)
            ->fromListings((new ListingHistoriesBuilder)->build($product, 'price'), dropOutliers: false)
            ->filter(fn (float $value, string $date): bool => $date >= $since && $value > 0)
            ->values()
            ->all();

        $parts = [];

        if ($cheapest !== null) {
            $parts[] = __('Cheapest in stock today: :price at :store', ['price' => $cheapest->getPriceFormatted(), 'store' => $cheapest->getStoreName()]);
        }

        // Without one currency, the daily lows mix amounts in different currencies.
        if ($days !== [] && PriceCacheDto::verdictCurrency($prices) !== null) {
            [$low] = ProductCardDto::meterRange($days, min($days), max($days), $cheapest?->getPrice() ?? 0.0, $product->ignore_price_below, $product->ignore_price_above);
            $parts[] = __('12-month low: :price', ['price' => $money($low)]);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Without a comparison there is no best price, so the headline points to
     * the table instead of naming a store.
     */
    private static function headline(string $verdictTone, ?string $store, bool $mixedCurrencies = false): string
    {
        if ($mixedCurrencies) {
            return __('Compare the stores below');
        }

        return match ($verdictTone) {
            'great', 'good' => __('Buy now at :store', ['store' => $store]),
            'fair' => __('A fair price at :store', ['store' => $store]),
            'pricey', 'wait' => __('Consider waiting'),
            default => __('Best price at :store', ['store' => $store]),
        };
    }

    /**
     * The alert target. A price alert compares the target with the price the
     * store charges on each in-stock listing, so this uses the lowest of those
     * prices. The meter shows unit prices, so the target marker shows only when
     * that listing is a single item.
     *
     * @param  callable(float): string  $money
     * @return ?array{price: string, note: string, position: ?float, reached: bool}
     */
    private static function target(Product $product, callable $money, float $low, float $high): ?array
    {
        $target = (float) ($product->notify_price ?? 0);

        if ($target <= 0) {
            return null;
        }

        $cheapest = $product->cheapestInStockListing();
        $current = $cheapest?->getPrice() ?? 0.0;
        $reached = $current > 0 && $current <= $target;
        $onMeter = $high > 0 && $cheapest !== null && ! $cheapest->hasPriceFactor();

        return [
            'price' => $money($target),
            'note' => match (true) {
                $reached && $cheapest->hasPriceFactor() => __('Reached at :store (:price pack)', ['store' => $cheapest->getStoreName(), 'price' => $cheapest->getPriceFormatted()]),
                $reached => __('Reached at :store', ['store' => $cheapest->getStoreName()]),
                $current <= 0 => __('No listing in stock'),
                default => __(':amount away', ['amount' => $money($current - $target)]),
            },
            'position' => $onMeter ? ProductCardDto::meterPosition($target, $low, $high) : null,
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

        $lastScrape = $cache->getLastCheckDate();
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
            'stale' => ! $cache->isLastScrapeSuccessful() || $cache->isOverdue(),
            'url' => $cache->getUrl(),
            'urlId' => $cache->getUrlId(),
            'currency' => $cache->getCurrency(),
            'cache' => $cache,
        ];
    }
}
