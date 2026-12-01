<?php

namespace Tests\Traits;

use App\Models\Product;
use App\Services\Insights\ProductInsights;

trait DealScoreTrait
{
    /**
     * Give the product a fixed deal score. The rest of the insights cache is
     * built from the product's real price history, so the cache is complete,
     * as it is in the app.
     *
     * @param  array{score?: float, verdictKey: string, verdict?: string, isAllTimeLow?: bool, lowConfidence?: bool}  $dealScore
     */
    protected function setDealScore(Product $product, array $dealScore): Product
    {
        $insights = ProductInsights::build($product)->toArray();
        $insights['dealScore'] = array_merge([
            'score' => 5.0,
            'verdict' => $dealScore['verdictKey'],
            'isAllTimeLow' => false,
            'lowConfidence' => false,
        ], $dealScore);

        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        return $product->fresh();
    }
}
