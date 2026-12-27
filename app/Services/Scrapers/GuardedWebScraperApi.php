<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use Illuminate\Support\Facades\Cache;
use Jez500\WebScraperForLaravel\Drivers\WebScraperDriverInterface;
use Jez500\WebScraperForLaravel\WebScraperApi;

/**
 * The package browser scraper, with the URL checked by PublicUrlGuard before the
 * scraper service fetches it (SSRF protection). AppServiceProvider binds it in
 * place of WebScraperApi.
 *
 * The browser in the scraper service follows redirects and does its own DNS
 * lookups. So GuardedApiDriver also checks the page that the browser ended on,
 * and discards its content when that page is not public.
 */
class GuardedWebScraperApi extends WebScraperApi implements KeepsPage
{
    public function __construct(?WebScraperDriverInterface $driver = null)
    {
        parent::__construct($driver ?? resolve(GuardedApiDriver::class));
    }

    public function get(): self
    {
        try {
            resolve(PublicUrlGuard::class)->assertPublic($this->url);
        } catch (UnsafeUrlException $e) {
            $this->body = '';
            $this->errors[] = [
                'message' => $e->getMessage(),
                'code' => 0,
            ];
            logger()->warning('Refused to scrape URL', ['url' => $e->url, 'reason' => $e->reason]);

            return $this;
        }

        parent::get();

        // The package caches the empty body of a failed fetch, so later calls would
        // get an empty page with no error until the cache expires. Drop it.
        if ($this->useCache && $this->body === '' && $this->errors !== []) {
            $this->forgetPage();
        }

        return $this;
    }

    public function forgetPage(): void
    {
        Cache::forget($this->getCacheKey((string) $this->url));
    }

    /**
     * The package merges the scraper options last, so a `url` option would replace
     * the URL that get() checked. Put the checked URL back after the merge.
     *
     * @return array<string, mixed>
     */
    public function getRequestParams(): array
    {
        return array_merge(parent::getRequestParams(), ['url' => $this->url]);
    }
}
