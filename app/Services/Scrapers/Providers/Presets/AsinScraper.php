<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\ProductApiScraper;
use App\Services\ScrapeUrl;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Psr\Http\Message\ResponseInterface;

/**
 * The scraper of the Asin preset. On top of ProductApiScraper it:
 *
 * - turns off the drop alert email of a product that this request added (201),
 *   because Asin bills each alert email in credits. A product that the account
 *   already tracked (200) is left as it is.
 * - reports a check that did not go through (paused product, no credits, first
 *   check still running) as an error, so the previous price is not saved again
 *   and the answer is not cached.
 */
class AsinScraper extends ProductApiScraper
{
    /**
     * The status of the last API response.
     */
    protected ?int $lastStatus = null;

    public function __construct(protected AsinProvider $asin)
    {
        parent::__construct($asin);
    }

    public function getRequest(): PendingRequest
    {
        return parent::getRequest()->withResponseMiddleware(function (ResponseInterface $response): ResponseInterface {
            $this->lastStatus = $response->getStatusCode();

            return $response;
        });
    }

    protected function fetch(array $request): ?string
    {
        $this->lastStatus = null;
        $startedAt = microtime(true);
        $body = parent::fetch($request);

        if ($body === null) {
            return null;
        }

        $data = (array) json_decode($body, true);

        if ($this->lastStatus() === 201 && data_get($data, 'alert_on_drop') === true) {
            $this->turnOffDropAlert(data_get($data, 'product_id'), $startedAt);
        }

        $problem = $this->asin->checkProblem($data);

        if ($problem !== null) {
            $this->errors[] = [
                'message' => $this->hideSecrets($problem),
                'code' => 0,
                ScrapeUrl::PROVIDER_ERROR_KEY => true,
            ];
            logger()->warning('Scraper provider check did not go through', [
                'provider' => $this->asin->key(),
                'status' => data_get($data, 'status'),
                'last_error' => data_get($data, 'last_error'),
            ]);

            return null;
        }

        return $body;
    }

    /**
     * The status of the last API response, set by the response middleware of
     * getRequest(), or null before any response.
     */
    public function lastStatus(): ?int
    {
        return $this->lastStatus;
    }

    /**
     * Turn off the drop alert of a product added by this request. A failure is
     * logged and does not fail the scrape: the price is already read.
     *
     * The request timeout is the time the whole scrape may take (meta extraction
     * hands out the rest of a shared budget), so the PATCH only gets what the
     * POST left, and is skipped when less than a second remains.
     *
     * @param  float  $startedAt  When the POST started, from microtime(true).
     */
    protected function turnOffDropAlert(mixed $productId, float $startedAt): void
    {
        if (! is_string($productId) || preg_match('/^[A-Za-z0-9-]{1,64}$/', $productId) !== 1) {
            logger()->warning('Scraper provider product id is missing, drop alert left on', ['provider' => $this->asin->key()]);

            return;
        }

        $request = parent::getRequest();
        $timeout = $this->getRequestTimeout();

        if ($timeout > 0) {
            $remaining = (int) floor($timeout - (microtime(true) - $startedAt));

            if ($remaining < 1) {
                logger()->warning('Scraper provider had no time left to turn off the drop alert', ['provider' => $this->asin->key()]);

                return;
            }

            $connectTimeout = $this->getConnectTimeout();
            $request = $request->timeout($remaining)
                ->connectTimeout($connectTimeout > 0 ? min($connectTimeout, $remaining) : $remaining);
        }

        try {
            $response = $request->patch('/products/'.$productId, ['alert_on_drop' => false]);
        } catch (Exception $e) {
            logger()->warning('Scraper provider could not turn off the drop alert', [
                'provider' => $this->asin->key(),
                'error' => $this->hideSecrets($e->getMessage()),
            ]);

            return;
        }

        if (! $response->successful()) {
            logger()->warning('Scraper provider could not turn off the drop alert', [
                'provider' => $this->asin->key(),
                'status' => $response->status(),
            ]);
        }
    }
}
