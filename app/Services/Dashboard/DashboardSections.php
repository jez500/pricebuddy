<?php

namespace App\Services\Dashboard;

use App\Dto\PriceCacheDto;
use App\Enums\StockStatus;
use App\Enums\Trend;
use App\Filament\Resources\ProductResource;
use App\Models\Notification;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Notifications\PriceAlertNotification;
use App\Notifications\StockAlertNotification;
use App\Services\Helpers\CurrencyHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DashboardSections
{
    private const BUY_NOW_MIN_SCORE = 6.0;

    private const BUY_NOW_LIMIT = 6;

    private const RECENTLY_DROPPED_LIMIT = 6;

    private const NEEDS_ATTENTION_LIMIT = 15;

    private const PANEL_LIMIT = 5;

    /** @var ?Collection<int, Product> */
    private ?Collection $trackedProducts = null;

    /** @var ?Collection<int, Product> */
    private ?Collection $unpausedProducts = null;

    public function __construct(private readonly User $user) {}

    /**
     * Products belonging to the user that are published and have a usable
     * materialized price cache (matches the widget's `price_cache[0]` guard).
     * Memoized: repeated calls within one instance reuse the same query.
     *
     * @return Collection<int, Product>
     */
    private function trackedProducts(): Collection
    {
        return $this->trackedProducts ??= Product::query()
            ->where('user_id', $this->user->id)
            ->published()
            ->get()
            ->filter(fn (Product $p): bool => $this->isTracked($p))
            ->values();
    }

    /**
     * Whether a product has a usable materialized price cache (matches the
     * widget's `price_cache[0]` guard). Shared by `trackedProducts()` and
     * `needsAttention()` so the "excluded from all sections" invariant lives
     * in one place.
     */
    private function isTracked(Product $p): bool
    {
        return $p->current_price > 0 && ! empty($p->price_cache);
    }

    /**
     * @return array{tracked:int, atLowest:int, belowAverage:int, outOfStock:int, potentialSavings:float}
     */
    public function statBar(): array
    {
        $products = $this->trackedProducts();

        return [
            'tracked' => $products->count(),
            'atLowest' => $products->filter(fn (Product $p): bool => $p->trend === Trend::Lowest->value)->count(),
            'belowAverage' => $products->filter(fn (Product $p): bool => in_array($p->trend, [Trend::Down->value, Trend::Lowest->value], true))->count(),
            'outOfStock' => $products->filter(fn (Product $p): bool => $this->isOutOfStock($p))->count(),
            'potentialSavings' => round($products->sum(fn (Product $p): float => max(0, $p->getPriceCacheAggregate('avg') - $p->current_price)), 2),
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    public function buyNow(): Collection
    {
        return $this->buyNowCandidates()->take(self::BUY_NOW_LIMIT);
    }

    /**
     * The number of products that are good to buy, and how much less they cost
     * together than their average prices. The panel heading shows both.
     *
     * @return array{count:int, savings:float, savingsFormatted:string}
     */
    public function buyNowSummary(): array
    {
        $products = $this->buyNowCandidates();
        $savings = round($products->sum(fn (Product $p): float => max(0, $p->getPriceCacheAggregate('avg') - $p->current_price)), 2);
        $first = $products->first()?->getPriceCache()->first();

        return [
            'count' => $products->count(),
            'savings' => $savings,
            'savingsFormatted' => CurrencyHelper::toString($savings, 2, $first?->getLocale(), $first?->getCurrency()),
        ];
    }

    /**
     * All products with a deal score of 6 or more. All-time lows come first.
     *
     * @return Collection<int, Product>
     */
    private function buyNowCandidates(): Collection
    {
        return $this->trackedProducts()
            ->filter(fn (Product $p): bool => (float) data_get($p->insights_cache, 'dealScore.score', 0) >= self::BUY_NOW_MIN_SCORE)
            ->sortByDesc(fn (Product $p): array => [
                (bool) data_get($p->insights_cache, 'dealScore.isAllTimeLow', false) ? 1 : 0,
                (float) data_get($p->insights_cache, 'dealScore.score', 0),
            ])
            ->values();
    }

    /**
     * Each listing whose last check failed, for the "Needs attention" panel.
     * The list holds at most 5 rows. Use failedListingCount() for the total.
     *
     * @return list<array{title:string, store:string, detail:string, url:string}>
     */
    public function failedListings(): array
    {
        $rows = [];
        foreach ($this->unpausedProducts() as $product) {
            foreach ($this->failingListingsOf($product) as $listing) {
                $rows[] = [
                    'title' => $product->title,
                    'store' => $listing['store'],
                    'detail' => $listing['lastGood'] ? __('last good price :ago', ['ago' => $listing['lastGood']]) : __('no price found yet'),
                    'url' => ProductResource::getUrl('view', ['record' => $product]),
                ];
                if (count($rows) >= self::PANEL_LIMIT) {
                    return $rows;
                }
            }
        }

        return $rows;
    }

    /**
     * The failing listings of one product: each price cache row whose last
     * check failed, and each listing with no cache row. A listing gets a
     * cache row only when a check finds a price or a stock status, so a
     * listing without one has never had a good check.
     *
     * @return list<array{store:string, lastGood:?string}>
     */
    private function failingListingsOf(Product $product): array
    {
        $cache = $product->getPriceCache();
        $failing = $cache
            ->reject(fn (PriceCacheDto $price): bool => $price->isLastScrapeSuccessful())
            ->map(fn (PriceCacheDto $price): array => [
                'store' => (string) $price->getStoreName(),
                'lastGood' => $price->getLastScrapeDate()?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true),
            ])
            ->values()
            ->all();

        $cachedUrlIds = $cache->map(fn (PriceCacheDto $price): ?int => $price->getUrlId())->filter()->all();

        /** @var Url $url */
        foreach ($product->urls as $url) {
            if (! in_array($url->id, $cachedUrlIds, true)) {
                $failing[] = ['store' => (string) $url->store?->name, 'lastGood' => null];
            }
        }

        return $failing;
    }

    /**
     * Price and stock alerts sent to the user in the last 7 days, newest first.
     *
     * @return list<array{title:string, detail:string, when:string, url:?string}>
     */
    public function recentAlerts(int $days = 7): array
    {
        return Notification::query()
            ->where('notifiable_type', $this->user->getMorphClass())
            ->where('notifiable_id', $this->user->getKey())
            ->whereIn('type', [PriceAlertNotification::class, StockAlertNotification::class])
            ->where('created_at', '>=', now()->subDays($days))
            ->latest()
            ->limit(self::PANEL_LIMIT)
            ->get()
            ->map(fn (Notification $notification): array => [
                'title' => (string) data_get($notification->data, 'title', ''),
                'detail' => strip_tags((string) data_get($notification->data, 'body', '')),
                'when' => $notification->created_at->isToday() ? __('Today') : $notification->created_at->translatedFormat('D'),
                'url' => data_get($notification->data, 'actions.0.url'),
            ])
            ->values()
            ->all();
    }

    /**
     * The number of price and stock alerts sent in the last 7 days.
     */
    public function recentAlertCount(int $days = 7): int
    {
        return Notification::query()
            ->where('notifiable_type', $this->user->getMorphClass())
            ->where('notifiable_id', $this->user->getKey())
            ->whereIn('type', [PriceAlertNotification::class, StockAlertNotification::class])
            ->where('created_at', '>=', now()->subDays($days))
            ->count();
    }

    /**
     * The user's published products that are not paused.
     *
     * @return Collection<int, Product>
     */
    private function unpausedProducts(): Collection
    {
        return $this->unpausedProducts ??= Product::query()
            ->where('user_id', $this->user->id)
            ->published()
            ->where('paused', false)
            ->with('urls.store')
            ->get();
    }

    /**
     * @return Collection<int, Product>
     */
    public function recentlyDropped(int $days = 7): Collection
    {
        $droppedIds = Product::query()
            ->where('user_id', $this->user->id)
            ->published()
            ->lowestPriceInDays($days)
            ->pluck('id');

        return $this->trackedProducts()
            ->filter(fn (Product $p): bool => $droppedIds->contains($p->id))
            ->sortByDesc(fn (Product $p): float => $p->getPriceCacheAggregate('avg') - $p->current_price)
            ->values()
            ->take(self::RECENTLY_DROPPED_LIMIT);
    }

    /**
     * Non-paused, published products with a failed/stale last scrape. The
     * `favourite` filter is intentionally relaxed here: a non-favourite
     * product that is failing to scrape must still surface so the user
     * notices it.
     *
     * @return Collection<int, Product>
     */
    public function needsAttention(): Collection
    {
        return Product::query()
            ->where('user_id', $this->user->id)
            ->published()
            ->where('paused', false)
            ->get()
            ->filter(fn (Product $p): bool => $this->isTracked($p) && ! $p->is_last_scrape_successful)
            ->values()
            ->take(self::NEEDS_ATTENTION_LIMIT);
    }

    /**
     * Number of listings (URLs) whose last check failed or is stale, across the
     * user's published products that are not paused. The sidebar health card
     * shows this number.
     */
    public function failedListingCount(): int
    {
        return $this->unpausedProducts()
            ->sum(fn (Product $p): int => count($this->failingListingsOf($p)));
    }

    /**
     * A product is considered out of stock when any cached price row's
     * `availability` matches `StockStatus::OutOfStock` (see
     * `PriceCacheDto::toArray()`, which stores `null` for in-stock rows and
     * the enum's string value otherwise).
     */
    private function isOutOfStock(Product $p): bool
    {
        return collect($p->price_cache)
            ->contains(fn ($row): bool => ($row['availability'] ?? null) === StockStatus::OutOfStock->value);
    }
}
