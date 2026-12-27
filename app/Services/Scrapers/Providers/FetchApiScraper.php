<?php

namespace App\Services\Scrapers\Providers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Helpers\HtmlEncodingHelper;
use App\Services\Helpers\SecretSettingsHelper;
use App\Services\Scrapers\KeepsPage;
use App\Services\Scrapers\PublicUrlGuard;
use App\Services\ScrapeUrl;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Jez500\WebScraperForLaravel\AbstractWebScraper;

/**
 * Fetches a page through a FetchApiProvider: it sends the target URL to the API
 * and reads the page HTML from the response.
 *
 * Like Utf8WebScraperHttp, PublicUrlGuard checks the target URL before the cache,
 * a target 404 or 410 page is still parsed, other errors are not cached, and the
 * body is converted to UTF-8. The API endpoint is not checked, because only an
 * admin sets it and it can be a self-hosted service.
 *
 * The API key never appears in an error message, a log entry or the cache key.
 */
class FetchApiScraper extends AbstractWebScraper implements KeepsPage
{
    /**
     * Target statuses whose page is still parsed, so the soft 404 check works.
     */
    protected const array PARSED_ERROR_STATUSES = [404, 410];

    /**
     * The most characters of an API error detail that the error message shows.
     */
    protected const int MAX_DETAIL_LENGTH = 200;

    /**
     * The provider's timeout is the default. ScrapeUrl sets the effective timeout
     * over it, which keeps a lower timeout that its caller set.
     */
    public function __construct(protected FetchApiProvider $provider)
    {
        parent::__construct();

        if ($provider->requestTimeout() !== null) {
            $this->setRequestTimeout($provider->requestTimeout());
        }
    }

    /**
     * Keep only the store options that the provider allows. An option can never
     * set the URL param or the auth param.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function setOptions(array $options): static
    {
        $allowed = $this->provider->storeOptionKeys();
        $kept = [];
        $ignored = [];

        foreach ($options as $key => $value) {
            $key = trim((string) $key);

            if ($key === '') {
                continue;
            }

            if (in_array($key, $allowed, true) && ! $this->isReservedParam($key)) {
                $kept[$key] = is_string($value) ? trim($value) : $value;
            } else {
                $ignored[] = $key;
            }
        }

        if ($ignored !== []) {
            logger()->warning('Scraper provider ignored store options that it does not allow', [
                'provider' => $this->provider->key(),
                'keys' => $ignored,
            ]);
        }

        $this->options = $kept;

        return $this;
    }

    public function get(): static
    {
        // Check before the cache, so a cached body of a refused URL is not returned.
        try {
            resolve(PublicUrlGuard::class)->assertPublic((string) $this->url);
        } catch (UnsafeUrlException $e) {
            $this->refuse($e);

            return $this;
        }

        // A null body is not cached, so the next scrape asks the API again.
        $body = $this->useCache === true
            ? Cache::remember(
                $this->requestCacheKey(),
                now()->addMinutes($this->cacheMinsTtl),
                fn () => $this->fetchHtml()
            )
            : $this->fetchHtml();

        $this->body = $body ?? '';

        return $this;
    }

    /**
     * The cache key: the provider key, the target URL and a hash of the settings
     * and params that change the result. It never holds the key or the password.
     */
    public function requestCacheKey(): string
    {
        $fingerprint = [
            'endpoint' => $this->splitEndpoint($this->provider->endpoint()),
            'method' => strtoupper($this->provider->method()),
            'request_format' => $this->provider->requestFormat(),
            'url_param' => $this->provider->urlParam(),
            'params' => [...$this->provider->extraParams(), ...$this->options],
            'response_format' => $this->provider->responseFormat(),
            'html_path' => $this->provider->htmlPath(),
            'html_base64' => $this->provider->htmlBase64(),
            'target_status' => $this->provider->targetStatus(),
        ];

        // serialize() is binary-safe. json_encode() returns false for a decoded query byte
        // that is not valid UTF-8, and different fingerprints would share one key.
        return $this->getCacheKey($this->provider->key().':'.$this->url.':'.md5(serialize($fingerprint)));
    }

    public function forgetPage(): void
    {
        Cache::forget($this->requestCacheKey());
    }

    public function getRequest(): PendingRequest
    {
        return parent::getRequest()
            ->timeout($this->getRequestTimeout());
    }

    /**
     * Ask the API for the page. Returns null and adds an error when it fails.
     */
    protected function fetchHtml(): ?string
    {
        try {
            $response = $this->send();
        } catch (Exception $e) {
            $reason = $this->hideSecrets($this->stripQueryStrings($e->getMessage()));

            $this->errors[] = [
                'message' => __(':provider API request failed: :reason', [
                    'provider' => $this->provider->label(),
                    'reason' => $reason,
                ]),
                'code' => 0,
            ];
            logger()->error('Scraper provider request failed', [
                'provider' => $this->provider->key(),
                'error' => $reason,
            ]);

            return null;
        }

        $targetStatus = $this->readTargetStatus($response);

        // The request does not follow redirects, so a redirect cannot reach an internal host.
        // A failed response whose target status is missing is an API error.
        if ($response->redirect() || ($response->failed() && ! in_array($targetStatus, self::PARSED_ERROR_STATUSES, true))) {
            $this->addApiError($response);

            return null;
        }

        if ($targetStatus !== null && $targetStatus >= 400 && ! in_array($targetStatus, self::PARSED_ERROR_STATUSES, true)) {
            $this->errors[] = [
                'message' => 'HTTP '.$targetStatus.' response',
                'code' => $targetStatus,
            ];

            return null;
        }

        $html = $this->readHtml($response);

        if ($html === null) {
            $this->errors[] = [
                'message' => __(':provider API response has no page HTML', ['provider' => $this->provider->label()]),
                'code' => $response->status(),
                ScrapeUrl::PROVIDER_ERROR_KEY => true,
            ];
            logger()->error('Scraper provider response has no page HTML', [
                'provider' => $this->provider->key(),
                'html_path' => $this->provider->htmlPath(),
            ]);

            return null;
        }

        return HtmlEncodingHelper::toUtf8($html, $this->contentTypeFor($response));
    }

    /**
     * Build and send the API request. The URL param and the auth param are set
     * last, so no other param can replace them.
     */
    protected function send(): Response
    {
        [$endpoint, $query] = $this->splitEndpoint($this->provider->endpoint());
        $json = $this->provider->requestFormat() === 'json';

        $params = [
            ...$this->provider->extraParams(),
            ...($json ? array_map(FetchApiProvider::jsonValue(...), $this->options) : $this->options),
            $this->provider->urlParam() => (string) $this->url,
        ];

        $request = $this->getRequest()->withOptions(['allow_redirects' => false]);
        $auth = $this->provider->auth();
        $key = (string) $this->provider->apiKey();

        switch ($auth['type']) {
            case 'query':
                $authParam = $this->authParam();
                $query = $json ? [...$query, $authParam => $key] : $query;
                $params = $json ? $params : [...$params, $authParam => $key];
                break;
            case 'bearer':
                $request = $request->withToken($key);
                break;
            case 'basic':
                $request = $request->withBasicAuth($key, (string) $this->provider->basicPassword());
                break;
            case 'basic_key':
                $request = $request->withBasicAuth($key, '');
                break;
            case 'none':
                break;
            default:
                throw new InvalidArgumentException('Unknown auth type "'.$auth['type'].'"');
        }

        $options = [];

        if ($json) {
            $body = [];

            foreach ($params as $name => $value) {
                data_set($body, (string) $name, $value);
            }

            $options['json'] = $body;
        } else {
            $query = [...$query, ...$params];
        }

        if ($query !== []) {
            $request = $request->withQueryParameters($query);
        }

        return $request->send(strtoupper($this->provider->method()), $endpoint, $options);
    }

    /**
     * Split the endpoint into its URL and its query params. The HTTP client would
     * replace a query string in the URL with the request params.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    protected function splitEndpoint(string $endpoint): array
    {
        $parts = explode('?', $endpoint, 2);
        $query = [];

        foreach (explode('&', $parts[1] ?? '') as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $query[urldecode($name)] = urldecode($value);
        }

        return [$parts[0], $query];
    }

    protected function readTargetStatus(Response $response): ?int
    {
        $source = $this->provider->targetStatus();
        $name = (string) ($source['name'] ?? '');

        $status = match ($source['type']) {
            'header' => $name !== '' ? $response->header($name) : null,
            'json' => $name !== '' ? data_get($response->json(), $name) : null,
            default => $response->status(),
        };

        return is_numeric($status) ? (int) $status : null;
    }

    protected function readHtml(Response $response): ?string
    {
        $html = $this->provider->responseFormat() === 'json'
            ? data_get($response->json(), (string) $this->provider->htmlPath())
            : $response->body();

        if (! is_string($html) || $html === '') {
            return null;
        }

        if ($this->provider->htmlBase64()) {
            $html = base64_decode($html, true);

            return $html === false || $html === '' ? null : $html;
        }

        return $html;
    }

    /**
     * The charset hint for the HTML. Text from a JSON response is already UTF-8,
     * base64 bytes have no hint, so their meta charset decides.
     */
    protected function contentTypeFor(Response $response): ?string
    {
        if ($this->provider->htmlBase64()) {
            return null;
        }

        return $this->provider->responseFormat() === 'json'
            ? 'text/html; charset=utf-8'
            : $response->header('Content-Type');
    }

    protected function addApiError(Response $response): void
    {
        $status = $response->status();
        $detail = $this->errorDetail($response);
        $replace = ['provider' => $this->provider->label(), 'status' => $status];

        $this->errors[] = [
            'message' => $detail === null
                ? __(':provider API error (:status)', $replace)
                : __(':provider API error (:status): :detail', [...$replace, 'detail' => $detail]),
            'code' => $status,
            ScrapeUrl::PROVIDER_ERROR_KEY => true,
        ];
        logger()->error('Scraper provider API error', [
            'provider' => $this->provider->key(),
            'status' => $status,
        ]);
    }

    /**
     * The `error`, `message` or `detail` text of a JSON error body, with secrets removed.
     */
    protected function errorDetail(Response $response): ?string
    {
        $json = $response->json();

        if (! is_array($json)) {
            return null;
        }

        foreach (['error.message', 'error', 'message', 'detail'] as $path) {
            $value = data_get($json, $path);

            if (is_string($value) && trim($value) !== '') {
                return Str::limit($this->hideSecrets($this->stripQueryStrings(trim($value))), self::MAX_DETAIL_LENGTH);
            }
        }

        return null;
    }

    /**
     * Remove the API key, the basic auth password, the basic auth header values
     * and every other secret setting of the provider from a text.
     */
    protected function hideSecrets(string $text): string
    {
        $key = (string) $this->provider->apiKey();
        $password = (string) $this->provider->basicPassword();
        $basic = $key !== '' ? [base64_encode($key.':'.$password), base64_encode($key.':')] : [];
        $declared = array_map(fn (string $field): mixed => $this->provider->setting($field), $this->provider->secretFields());

        return SecretSettingsHelper::redact($text, array_filter([$key, $password, ...$basic, ...$declared], is_string(...)));
    }

    /**
     * Drop query strings from URLs in a text, because the key can be in one.
     */
    protected function stripQueryStrings(string $text): string
    {
        return (string) preg_replace('~(https?://[^\s?#]+)[?#][^\s]*~i', '$1', $text);
    }

    protected function authParam(): string
    {
        $param = $this->provider->auth()['param'] ?? '';

        return $param !== '' ? $param : 'api_key';
    }

    /**
     * True when the param would set or nest inside the URL param or the auth param.
     */
    protected function isReservedParam(string $key): bool
    {
        $reserved = [$this->provider->urlParam()];

        if ($this->provider->auth()['type'] === 'query') {
            $reserved[] = $this->authParam();
        }

        foreach ($reserved as $param) {
            if ($key === $param || str_starts_with($key, $param.'.') || str_starts_with($param, $key.'.')) {
                return true;
            }
        }

        return false;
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
}
