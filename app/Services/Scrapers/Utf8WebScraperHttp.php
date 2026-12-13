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
 * A proxy can be set per store (see setProxy()). For socks4 and socks5 proxies
 * curl resolves the target locally, so the request is still pinned to the address
 * the guard checked. http(s), socks4a and socks5h proxies resolve the target
 * themselves: the guard still checks the target URL, but only the proxy can
 * enforce the address it connects to, so they are used only when the operator
 * trusts the proxy (see SCRAPER_TRUST_PROXY_TARGET_RESOLUTION).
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
                $this->assertProxyMayResolveTarget($guard, $url);

                $options['proxy'] = $this->proxy;

                // curl resolves the target itself for socks4 and socks5 (but not
                // the *a/*h variants), so pin the checked address there too.
                if ($this->proxyResolvesTargetLocally()) {
                    $options += $guard->pinnedRequestOptions($url, $ips);
                }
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
     * The proxy schemes where curl resolves the target hostname locally, so the
     * request can be pinned to the address the guard checked. http(s), socks4a
     * and socks5h proxies resolve the target themselves.
     */
    protected function proxyResolvesTargetLocally(): bool
    {
        $scheme = strtolower((string) parse_url((string) $this->proxy, PHP_URL_SCHEME));

        return in_array($scheme, ['socks4', 'socks5'], true);
    }

    /**
     * A proxy that resolves the target itself can connect to an address that the
     * guard did not check, for example after a DNS change or with split-horizon
     * DNS. Use one only when the operator trusts it to enforce the same
     * target-address restrictions, or when private hosts are allowed anyway.
     *
     * @throws UnsafeUrlException
     */
    protected function assertProxyMayResolveTarget(PublicUrlGuard $guard, string $url): void
    {
        if ($this->proxyResolvesTargetLocally() || $guard->allowsPrivateHosts()) {
            return;
        }

        if (config('price_buddy.trust_proxy_target_resolution', false) && $this->proxyEndpointIsTrusted($guard)) {
            return;
        }

        throw new UnsafeUrlException(UnsafeUrlException::REASON_PROXY_UNTRUSTED, $url);
    }

    /**
     * The trust flag covers only proxy endpoints the operator controls. A store
     * editor can set the proxy, so a trusted proxy must be a public host or one
     * the operator listed in SCRAPER_TRUSTED_PROXY_HOSTS; otherwise it could be
     * a loopback or private service. See PublicUrlGuard::hostIsPublic().
     */
    protected function proxyEndpointIsTrusted(PublicUrlGuard $guard): bool
    {
        $host = strtolower(trim((string) parse_url((string) $this->proxy, PHP_URL_HOST), '[]'));

        if ($host === '') {
            return false;
        }

        $allowed = array_map('strtolower', (array) config('price_buddy.trusted_proxy_hosts', []));

        return in_array($host, $allowed, true) || $guard->hostIsPublic($host);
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
