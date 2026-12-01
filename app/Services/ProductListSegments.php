<?php

namespace App\Services;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The filter chips on the products list, and the API segment filter. Each
 * segment is a set of product IDs.
 *
 * Trend, verdict and scrape health come from cached JSON and accessors, not
 * from columns. So this class loads the user's products, filters them in PHP
 * and caches the IDs of every segment, in one cache entry for each user. A
 * change to one of the user's products clears the cache (forget()). The cache
 * also expires after CACHE_SECONDS, because some rules depend on the time, for
 * example the age of a price.
 */
class ProductListSegments
{
    public const array SEGMENTS = ['all', 'good', 'lowest', 'pricey', 'alerts', 'attention', 'paused'];

    public const int CACHE_SECONDS = 300;

    /** @var ?array<string, list<int>> */
    private ?array $ids = null;

    public function __construct(private readonly User $user) {}

    /**
     * @return list<int>
     */
    public function ids(string $segment): array
    {
        return $this->segmentIds()[$segment] ?? [];
    }

    public function count(string $segment): int
    {
        return count($this->ids($segment));
    }

    /**
     * Clear the cached segments of a user. Call it after a change to one of
     * the user's products, also a quiet save that fires no model events.
     *
     * Inside a transaction, the cache clears after the outermost commit. Before
     * the commit, another request reads the old rows and could cache them as new.
     */
    public static function forget(int $userId): void
    {
        DB::afterCommit(fn () => Cache::forever(self::versionKey($userId), uniqid('', true)));
    }

    private static function versionKey(int $userId): string
    {
        return 'product-list-segments-version:'.$userId;
    }

    /**
     * @return array<string, list<int>>
     */
    private function segmentIds(): array
    {
        if ($this->ids !== null) {
            return $this->ids;
        }

        // One cache entry for each user, so a new build replaces the old one and
        // old builds do not stay in the cache store.
        $key = 'product-list-segments:'.$this->user->getKey();
        $state = $this->state();
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['state'] ?? null) === $state && is_array($cached['ids'] ?? null)) {
            return $this->ids = $cached['ids'];
        }

        $this->ids = $this->buildIds();
        Cache::put($key, ['state' => $state, 'ids' => $this->ids], self::CACHE_SECONDS);

        return $this->ids;
    }

    /**
     * The state the segments were built from: the version from forget(), and the
     * number and newest change of the user's products. A change that skips
     * forget() also changes the state.
     */
    private function state(): string
    {
        $userId = (int) $this->user->getKey();
        $latest = Product::query()->where('user_id', $userId)->toBase()
            ->selectRaw('count(*) as total, max(updated_at) as changed')->first();

        return implode(':', [
            (string) Cache::get(self::versionKey($userId), '0'),
            (string) ($latest->total ?? 0),
            (string) ($latest->changed ?? ''),
        ]);
    }

    /**
     * @return array<string, list<int>>
     */
    private function buildIds(): array
    {
        $products = Product::query()
            ->where('user_id', $this->user->getKey())
            ->with('urls')
            ->get();

        $ids = [];
        foreach (self::SEGMENTS as $segment) {
            $ids[$segment] = $products
                ->filter(fn (Product $product): bool => self::productMatches($segment, $product))
                ->map(fn (Product $product): int => (int) $product->getKey())
                ->values()
                ->all();
        }

        return $ids;
    }

    /**
     * Whether one product is in a segment. The dashboard watchlist uses this
     * to filter the cards it already loaded.
     */
    public static function productMatches(string $segment, Product $product): bool
    {
        return match ($segment) {
            'all' => true,
            'good' => ProductCardDto::for($product)->isGoodToBuy,
            'lowest' => ProductCardDto::for($product)->isAtLowest,
            'pricey' => in_array(ProductCardDto::for($product)->verdictTone, ['pricey', 'wait'], true),
            'alerts' => ! empty($product->notify_price) || ! empty($product->notify_percent)
                || $product->notify_in_stock || $product->notify_on_change,
            'attention' => ! $product->paused && self::hasFailingListing($product),
            'paused' => (bool) $product->paused,
            default => false,
        };
    }

    /**
     * Whether the last check of a listing failed, or a listing has no price
     * yet. A listing without a price has no cache row. This is the rule of
     * the Needs attention panel.
     */
    private static function hasFailingListing(Product $product): bool
    {
        $cache = $product->getPriceCache();

        if ($cache->contains(fn (PriceCacheDto $price): bool => ! $price->isLastScrapeSuccessful())) {
            return true;
        }

        return $product->urlsWithoutPriceCache()->isNotEmpty();
    }
}
