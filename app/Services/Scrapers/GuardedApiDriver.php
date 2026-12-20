<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use Jez500\WebScraperForLaravel\AbstractWebScraper;
use Jez500\WebScraperForLaravel\Drivers\ApiDriver;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Symfony\Component\HttpFoundation\Response;

/**
 * The package driver for the browser scraper service, with a check on the page the
 * browser ended on.
 *
 * The browser follows redirects and does its own DNS lookups, so a public URL can
 * end on an internal page. The service reports that final page as `url`. When it
 * is not public, or the service does not report it, the content is discarded, so
 * an internal page is never read back.
 */
class GuardedApiDriver extends ApiDriver
{
    public function fetch(AbstractWebScraper $scraper): string
    {
        if (! $scraper instanceof WebScraperApi) {
            throw new InvalidArgumentException('The API driver can only be used with WebScraperApi instances.');
        }

        try {
            $json = $this->getRequest($scraper)
                ->get($scraper->getScraperApiBaseUrl(), $scraper->getRequestParams())
                ->json();
        } catch (ConnectionException $e) {
            logger()->error($e->getMessage());
            $scraper->addError(['message' => $e->getMessage(), 'code' => $e->getCode()]);

            return '';
        }

        $fullContent = (string) data_get($json, 'fullContent', '');

        if ($fullContent === '') {
            $scraper->addError([
                'request_url' => $scraper->getScraperApiBaseUrl(),
                'message' => 'No content found',
                'code' => Response::HTTP_NO_CONTENT,
                'response' => $json,
            ]);

            return '';
        }

        $finalUrl = data_get($json, 'url');

        try {
            if (! is_string($finalUrl) || $finalUrl === '') {
                throw new UnsafeUrlException(UnsafeUrlException::REASON_UNRESOLVED, '');
            }

            resolve(PublicUrlGuard::class)->assertPublic($finalUrl);
        } catch (UnsafeUrlException $e) {
            $scraper->addError([
                'message' => is_string($finalUrl) && $finalUrl !== ''
                    ? $e->getMessage()
                    : 'The scraper service did not report the final page URL',
                'code' => 0,
            ]);
            logger()->warning('Discarded a browser scrape that ended on a refused URL', [
                'url' => $scraper->getUrl(),
                'final_url' => $finalUrl,
                'reason' => $e->reason,
            ]);

            return '';
        }

        return $fullContent;
    }
}
