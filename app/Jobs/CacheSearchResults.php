<?php

namespace App\Jobs;

use App\Models\ProductSource;
use App\Services\SearchService;
use Exception;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CacheSearchResults implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public $backoff = [30, 60, 120];

    /**
     * The number of seconds until the job times out.
     */
    public $timeout = 3600;

    // Bound the wait if a queued search is dropped before a worker picks it up.
    private const int QUEUED_SEARCH_SECONDS = 600;

    private ?string $searchPrefix = null;

    private ?string $lockOwner = null;

    /**
     * Search service instance.
     */
    protected SearchService $searchService;

    /**
     * Create a new job instance.
     */
    public function __construct(public string $searchQuery, public ?int $productSourceId = null) {}

    /** Reserve only web searches while they wait for a worker. */
    public static function dispatchWebSearch(string $query, string $prefix): bool
    {
        $job = new self($query);
        $job->searchPrefix = $prefix;
        $lock = Cache::lock($job->queueKey(), self::QUEUED_SEARCH_SECONDS);
        if (! $lock->get()) {
            return false;
        }

        $job->lockOwner = $lock->owner();
        try {
            dispatch($job);
        } catch (Throwable $e) {
            $lock->release();

            throw $e;
        }

        return true;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->searchService = SearchService::new($this->searchQuery, $this->searchPrefix);

        if ($this->lockOwner !== null) {
            // A delayed job can outlive its reservation. Let a newer owner run,
            // or reclaim the slot if the queue was simply slow.
            /** @var Lock $lock */
            $lock = Cache::lock($this->queueKey(), self::QUEUED_SEARCH_SECONDS, $this->lockOwner);
            if (! $lock->isOwnedByCurrentProcess() && ! $lock->get()) {
                return;
            }
            if ($this->searchService->getIsComplete()) {
                $lock->release();

                return;
            }
        }

        try {
            // If a product source ID is provided, set it on the search service
            if ($this->productSourceId) {
                $productSource = ProductSource::find($this->productSourceId);

                if ($productSource) {
                    $this->searchService->setProductSource($productSource);
                }
            }

            $this->searchService
                ->log('Job dispatched')
                ->build($this->searchQuery);
        } catch (Exception $e) {
            logger()->error('Search results caching failed', [
                'query' => $this->searchQuery,
                'product_source_id' => $this->productSourceId,
                'error' => $e->getMessage(),
            ]);

            $this->fail($e);

            return;
        }

        $this->releaseWebSearch();
    }

    // Keep the reservation between attempts. Laravel only calls failed()
    // once the job has failed permanently.
    public function failed(?Throwable $exception): void
    {
        $this->releaseWebSearch();
    }

    private function releaseWebSearch(): void
    {
        if ($this->lockOwner !== null) {
            Cache::restoreLock($this->queueKey(), $this->lockOwner)->release();
        }
    }

    private function queueKey(): string
    {
        return 'search:queued:'.md5($this->searchPrefix."\0".$this->searchQuery);
    }
}
