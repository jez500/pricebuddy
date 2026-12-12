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
 * lookups, so this check covers only the URL that the app sends. For that reason
 * the hosts of SCRAPER_ALLOWED_PRIVATE_HOSTS are not let through here: a listed
 * host could redirect the browser to a private host that is not listed.
 */
class GuardedWebScraperApi extends WebScraperApi
{
    public function get(): self
    {
        try {
            resolve(PublicUrlGuard::class)->assertPublic($this->url, allowListedHosts: false);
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
}
