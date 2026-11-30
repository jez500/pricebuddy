<?php

namespace App\Services;

use App\Dto\PriceCacheDto;
use App\Enums\Trend;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The filter chips on the products list. Each segment is a set of product IDs.
 *
 * Trend, verdict and scrape health come from cached JSON and accessors, not
 * from columns. So this class loads the user's products one time and filters
 * them in PHP.
 */
class ProductListSegments
{
    public const array SEGMENTS = ['all', 'good', 'lowest', 'pricey', 'alerts', 'attention', 'paused'];

    /** @var ?Collection<int, Product> */
    private ?Collection $products = null;

    /** @var array<string, list<int>> */
    private array $ids = [];

    public function __construct(private readonly User $user) {}

    /**
     * @return list<int>
     */
    public function ids(string $segment): array
    {
        return $this->ids[$segment] ??= $this->products()
            ->filter(fn (Product $product): bool => $this->matches($segment, $product))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function count(string $segment): int
    {
        return count($this->ids($segment));
    }

    private function matches(string $segment, Product $product): bool
    {
        return self::productMatches($segment, $product);
    }

    /**
     * Whether one product is in a segment. The dashboard watchlist uses this
     * to filter the cards it already loaded.
     */
    public static function productMatches(string $segment, Product $product): bool
    {
        return match ($segment) {
            'all' => true,
            'good' => in_array(data_get($product->insights_cache, 'dealScore.verdictKey'), ['great', 'good'], true),
            'lowest' => $product->trend === Trend::Lowest->value,
            'pricey' => $product->trend === Trend::Up->value,
            'alerts' => ! empty($product->notify_price) || ! empty($product->notify_percent)
                || $product->notify_in_stock || $product->notify_on_change,
            'attention' => ! $product->paused && self::hasFailingListing($product),
            'paused' => (bool) $product->paused,
            default => false,
        };
    }

    /**
     * @return Collection<int, Product>
     */
    private function products(): Collection
    {
        return $this->products ??= Product::query()
            ->where('user_id', $this->user->id)
            ->with('urls')
            ->get();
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

        $cachedUrlIds = $cache->map(fn (PriceCacheDto $price): ?int => $price->getUrlId())->filter()->all();

        return $product->urls->contains(fn (Url $url): bool => ! in_array($url->id, $cachedUrlIds, true));
    }
}
