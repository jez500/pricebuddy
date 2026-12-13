<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Helpers\HtmlEncodingHelper;
use Exception;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Jez500\WebScraperForLaravel\WebScraperHttp;
use RuntimeException;

/**
 * The package scraper, with the response body converted to UTF-8 before it is
 * cached or parsed (#203). AppServiceProvider binds it in place of WebScraperHttp.
 *
 * Unlike the package scraper, an error response is reported as an error rather than
 * parsed, and is not cached. An error page can still carry a title, so parsing it
 * would read as a product page with no price.
 *
 * PublicUrlGuard checks the URL before each request, and again for each redirect.
 * The request connects only to an address the guard checked (SSRF protection).
 *
 * A proxy can be set per store (see setProxy()). The request then connects to the
 * proxy instead of the checked address, so the DNS pinning is skipped; the guard
 * still checks the target URL before the request is sent.
 */
class Utf8WebScraperHttp extends WebScraperHttp
{
    /**
     * Error statuses whose page is still parsed: a removed product's page is how the
     * soft 404 check marks it discontinued.
     */
    protected const array PARSED_ERROR_STATUSES = [404, 410];

    /**
     * The most redirects one fetch follows. Guzzle's default is also 5.
     */
    protected const int MAX_REDIRECTS = 5;

    protected ?string $proxy = null;

    /**
     * Send requests through this proxy server, for example
     * `http://proxy.example.com:3128` or `socks5://proxy.example.com:1080`.
     * A bare `host:port` is treated as an http proxy. Null or an empty string
     * clears the proxy, so requests go direct.
     */
    public function setProxy(?string $proxy): self
    {
        $proxy = trim((string) $proxy);

        if ($proxy === '') {
            $this->proxy = null;
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*://#i', $proxy) === 1) {
            $this->proxy = $proxy;
        } else {
            $this->proxy = 'http://'.$proxy;
        }

        return $this;
    }

    public function getProxy(): ?string
    {
        return $this->proxy;
    }

    public function get(): self
    {
        // Check before the cache, so a cached body of a refused URL is not returned.
        try {
            resolve(PublicUrlGuard::class)->assertPublic($this->url);
        } catch (UnsafeUrlException $e) {
            $this->refuse($e);

            return $this;
        }

        $request = function (): ?string {
            try {
                $response = $this->fetch();

                if ($this->isFailedResponse($response)) {
                    $this->errors[] = [
                        'message' => 'HTTP '.$response->status().' response',
                        'code' => $response->status(),
                    ];

                    return null;
                }

                return HtmlEncodingHelper::toUtf8($response->body(), $response->header('Content-Type'));
            } catch (UnsafeUrlException $e) {
                $this->refuse($e);
            } catch (Exception $e) {
                $this->errors[] = [
                    'message' => $e->getMessage(),
                    'code' => $e->getCode(),
                ];
                logger()->error($e->getMessage());
            }

            return null;
        };

        // A null body is not cached, so the next scrape fetches the page again.
        $body = $this->useCache === true
            ? Cache::remember(
                $this->getCacheKey($this->url),
                now()->addMinutes($this->cacheMinsTtl),
                fn () => $request()
            )
            : $request();

        $this->body = $body ?? '';

        return $this;
    }

    /**
     * Send the GET request and follow redirects by hand, so that the guard checks
     * every hop. Guzzle would follow a redirect to an internal host unchecked.
     *
     * @throws UnsafeUrlException
     */
    protected function fetch(): Response
    {
        $guard = resolve(PublicUrlGuard::class);
        $url = $this->url;
        $cookies = $this->cookies;

        for ($redirects = 0; ; $redirects++) {
            $ips = $guard->assertPublic($url);

            $options = ['allow_redirects' => false];

            if ($this->proxy !== null) {
                // The proxy connects to the target, so it resolves the host:
                // there is no checked address to pin the request to.
                $options['proxy'] = $this->proxy;
            } else {
                $options += $guard->pinnedRequestOptions($url, $ips);
            }

            $response = $this->getRequestFor($cookies)
                ->withOptions($options)
                ->get($url);

            $location = $response->header('Location');

            if (! $response->redirect() || $location === '') {
                return $response;
            }

            if ($redirects >= self::MAX_REDIRECTS) {
                throw new RuntimeException('Too many redirects');
            }

            $next = (string) UriResolver::resolve(new Uri($url), new Uri($location));

            // Like Guzzle, do not send the store cookies to a different host.
            if (parse_url($next, PHP_URL_HOST) !== parse_url($url, PHP_URL_HOST)) {
                $cookies = '';
            }

            $url = $next;
        }
    }

    /**
     * The package request, with the Cookie header only when $cookies is not empty.
     */
    protected function getRequestFor(string $cookies): PendingRequest
    {
        $original = $this->cookies;
        $this->cookies = $cookies;

        try {
            return $this->getRequest();
        } finally {
            $this->cookies = $original;
        }
    }

    /**
     * A page fetched through a proxy is cached separately from the same page
     * fetched direct, so changing a store's proxy does not serve the old route's
     * page (which may be a block page) until the cache expires.
     */
    protected function getCacheKey(string $url): string
    {
        $key = parent::getCacheKey($url);

        return $this->proxy === null ? $key : $key.':proxy:'.md5($this->proxy);
    }

    protected function refuse(UnsafeUrlException $exception): void
    {
        $this->body = '';
        $this->errors[] = [
            'message' => $exception->getMessage(),
            'code' => 0,
        ];
        logger()->warning('Refused to scrape URL', ['url' => $exception->url, 'reason' => $exception->reason]);
    }

    protected function isFailedResponse(Response $response): bool
    {
        return $response->failed() && ! in_array($response->status(), self::PARSED_ERROR_STATUSES, true);
    }
}
