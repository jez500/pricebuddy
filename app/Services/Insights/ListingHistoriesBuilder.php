<?php

namespace App\Services\Insights;

use App\Dto\Insights\ListingHistory;
use App\Dto\PriceCacheDto;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\Url;
use Illuminate\Support\Collection;

class ListingHistoriesBuilder
{
    /**
     * Each listing's history. Unit prices are the default: listings with
     * different pack sizes then compare fairly, and the insights use the price
     * that the cards show. Pass 'price' for the price the store charges.
     *
     * @param  'unit_price'|'price'  $column
     * @return Collection<int, ListingHistory>
     */
    public function build(Product $product, string $column = 'unit_price'): Collection
    {
        $urls = $product->urls()->with('store')->get()->keyBy('id');
        $prices = $product->getPriceCache();
        $currency = PriceCacheDto::verdictCurrency($prices);
        $otherCurrencyUrlIds = $currency === null ? [] : $prices
            ->reject(fn (PriceCacheDto $price): bool => $price->getCurrency() === $currency)
            ->map(fn (PriceCacheDto $price): ?int => $price->getUrlId())
            ->filter()
            ->all();

        return $product->getPriceHistory($column)
            ->reject(fn (Collection $history, int $urlId): bool => in_array($urlId, $otherCurrencyUrlIds, true))
            ->map(function (Collection $history, int $urlId) use ($urls): ListingHistory {
                /** @var ?Url $url */
                $url = $urls->get($urlId);

                $store = $url?->store;

                return new ListingHistory(
                    storeName: $store->name ?? 'Unknown',
                    history: $history,
                    availability: $url->availability ?? StockStatus::InStock,
                    urlId: $urlId,
                );
            })
            ->values();
    }
}
