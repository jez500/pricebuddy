<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\CurrencyConverter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rebuild the price and insights caches of a store's products, in batches. Each
 * cache row holds the currency and locale of its store, so a change to them
 * needs this. Each run does one batch and then queues the next batch.
 */
class RefreshStoreProductCaches implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public static int $batchSize = 50;

    public $timeout = 300;

    public function __construct(public int $storeId, public int $afterId = 0) {}

    public function handle(): void
    {
        $store = Store::query()->find($this->storeId);

        if (! $store) {
            return;
        }

        // A new currency can need exchange rates before the caches convert it.
        $converter = CurrencyConverter::new();
        if ($this->afterId === 0 && $converter->isEnabled()) {
            $converter->syncRates();
        }

        $lastId = $store->refreshProductCacheBatch($this->afterId, self::$batchSize);

        if ($lastId !== null) {
            self::dispatch($this->storeId, $lastId);
        }
    }
}
