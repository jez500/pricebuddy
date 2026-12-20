<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use Jez500\WebScraperForLaravel\WebScraperApi;

/**
 * The package browser scraper, with the URL checked by PublicUrlGuard before the
 * scraper service fetches it (SSRF protection). AppServiceProvider binds it in
 * place of WebScraperApi.
 *
 * The browser in the scraper service follows redirects and does its own DNS
 * lookups, so this check covers only the URL that the app sends.
 */
class GuardedWebScraperApi extends WebScraperApi
{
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

        return $this;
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
