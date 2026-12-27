<?php

namespace App\Services\Scrapers;

/**
 * A scraper that keeps the page it fetched in the cache.
 */
interface KeepsPage
{
    /**
     * Drop the kept copy of the page, so that the next get() fetches it.
     */
    public function forgetPage(): void;
}
