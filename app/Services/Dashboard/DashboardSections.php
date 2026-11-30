<?php

namespace App\Services\Dashboard;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Enums\StockStatus;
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
    private const BUY_NOW_LIMIT = 6;

    private const RECENTLY_DROPPED_LIMIT = 6;

    private const PANEL_LIMIT = 5;

    /** @var ?Collection<int, Product> */
    private ?Collection $publishedFavourites = null;

    /** @var ?Collection<int, Product> */
    private ?Collection $trackedProducts = null;

    /** @var ?Collection<int, Product> */
    private ?Collection $unpausedProducts = null;

    public function __construct(private readonly User $user) {}

    /**
     * Favourite products belonging to the user that are published and have a usable
     * materialized price cache (matches the widget's `price_cache[0]` guard).
     * Memoized: repeated calls within one instance reuse the same query.
     *
     * @return Collection<int, Product>
     */
    private function trackedProducts(): Collection
    {
        return $this->trackedProducts ??= $this->publishedFavourites()
            ->filter(fn (Product $p): bool => $this->isTracked($p))
            ->values();
    }

    /**
     * All published favourite products of the user, memoized so the stat bar only queries once.
     *
     * @return Collection<int, Product>
     */
    private function publishedFavourites(): Collection
    {
        return $this->publishedFavourites ??= Product::query()
            ->where('user_id', $this->user->id)
            ->published()
            ->favourite()
            ->get();
    }

    /**
     * Whether a product has a usable materialized price cache (matches the
     * widget's `price_cache[0]` guard).
     */
    private function isTracked(Product $p): bool
    {
        return $p->current_price > 0 && ! empty($p->price_cache);
    }

    /**
     * The counts use the card numbers, so each count matches its list tab.
     * Potential savings is null when the products use different currencies.
     *
     * @return array{tracked:int, atLowest:int, belowAverage:int, outOfStock:int, potentialSavings:?string}
     */
    public function statBar(): array
    {
        $products = $this->trackedProducts();

        return [
            'tracked' => $products->count(),
            'atLowest' => $products->filter(fn (Product $p): bool => ProductCardDto::for($p)->isAtLowest)->count(),
            'belowAverage' => $products->filter(fn (Product $p): bool => ProductCardDto::for($p)->priceTone === 'good')->count(),
            // Counted over all published favourites: a product whose only URL is out of
            // stock has no current price, so it is never part of the tracked set.
            'outOfStock' => $this->publishedFavourites()->filter(fn (Product $p): bool => $this->isOutOfStock($p))->count(),
            'potentialSavings' => $this->formatSaving($products, $this->totalSaving($products)),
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
        $savings = $this->totalSaving($products) ?? 0.0;

        return [
            'count' => $products->count(),
            'savings' => $savings,
            'savingsFormatted' => (string) $this->formatSaving($products, $savings),
        ];
    }

    /**
     * The total amount the products cost below their average prices. It is null
     * when the products use different currencies, because those amounts cannot be added.
     *
     * @param  Collection<int, Product>  $products
     */
    private function totalSaving(Collection $products): ?float
    {
        $currencies = $products->map(fn (Product $p): ?string => ProductCardDto::for($p)->latestPrice?->getCurrency())->filter()->unique();

        return $currencies->count() > 1 ? null : round($products->sum(fn (Product $p): float => ProductCardDto::for($p)->saving), 2);
    }

    /**
     * The saving in the currency of the products. Null when there is no total.
     *
     * @param  Collection<int, Product>  $products
     */
    private function formatSaving(Collection $products, ?float $saving): ?string
    {
        if ($saving === null) {
            return null;
        }

        $first = $products->first()?->getPriceCache()->first();

        return CurrencyHelper::toString($saving, 2, $first?->getLocale(), $first?->getCurrency());
    }

    /**
     * All products that are good to buy, by the same rule as the "Good to buy"
     * tab. 12-month lows come first, then the best deal score.
     *
     * @return Collection<int, Product>
     */
    private function buyNowCandidates(): Collection
    {
        return $this->trackedProducts()
            ->filter(fn (Product $p): bool => ProductCardDto::for($p)->isGoodToBuy)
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
                    'detail' => collect([
                        $listing['reason'],
                        $listing['lastGood'] ? __('last good price :ago', ['ago' => $listing['lastGood']]) : __('no price found yet'),
                    ])->filter()->implode(' · '),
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
     * @return list<array{store:string, reason:?string, lastGood:?string}>
     */
    private function failingListingsOf(Product $product): array
    {
        $cache = $product->getPriceCache();
        $failing = $cache
            ->reject(fn (PriceCacheDto $price): bool => $price->isLastScrapeSuccessful())
            ->map(fn (PriceCacheDto $price): array => [
                'store' => (string) $price->getStoreName(),
                'reason' => $price->getCheckFailureReason()?->label(),
                'lastGood' => $price->getLastScrapeDate()?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true),
            ])
            ->values()
            ->all();

        $cachedUrlIds = $cache->map(fn (PriceCacheDto $price): ?int => $price->getUrlId())->filter()->all();

        /** @var Url $url */
        foreach ($product->urls as $url) {
            if (! in_array($url->id, $cachedUrlIds, true)) {
                $failing[] = ['store' => (string) $url->store?->name, 'reason' => $url->last_check_reason?->label(), 'lastGood' => null];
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
            ->sortByDesc(fn (Product $p): float => ProductCardDto::for($p)->saving)
            ->values()
            ->take(self::RECENTLY_DROPPED_LIMIT);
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
     * Number of listings that missed a whole scheduled check. When this is
     * more than 0, the scheduler or the queue worker may have stopped.
     */
    public function overdueListingCount(): int
    {
        return $this->unpausedProducts()
            ->sum(fn (Product $p): int => $p->getPriceCache()
                ->filter(fn (PriceCacheDto $price): bool => $price->isOverdue())
                ->count());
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
