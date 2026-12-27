<?php

namespace App\Services\Scrapers\Providers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Helpers\SecretSettingsHelper;
use App\Services\Scrapers\KeepsPage;
use App\Services\Scrapers\PublicUrlGuard;
use App\Services\ScrapeUrl;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Jez500\WebScraperForLaravel\AbstractWebScraper;

/**
 * Reads a product through a ProductApiProvider: it sends the product ID from the
 * URL to the API, and the JSON response becomes the body. JSON path strategies
 * can read any field, and getSchemaOrg() gives a schema.org Product built from
 * the provider's field map, so Schema.org strategies work.
 *
 * Like FetchApiScraper, PublicUrlGuard checks the product URL first, redirects
 * are not followed, failures are not cached, and the API key never appears in an
 * error message, a log entry or the cache key.
 */
class ProductApiScraper extends AbstractWebScraper implements KeepsPage
{
    /**
     * The most characters of an API error detail that the error message shows.
     */
    protected const int MAX_DETAIL_LENGTH = 200;

    /**
     * The provider's timeout is the default. ScrapeUrl sets the effective timeout
     * over it, which keeps a lower timeout that its caller set.
     */
    public function __construct(protected ProductApiProvider $provider)
    {
        parent::__construct();

        if ($provider->requestTimeout() !== null) {
            $this->setRequestTimeout($provider->requestTimeout());
        }
    }

    public function get(): static
    {
        $this->body = '';

        try {
            resolve(PublicUrlGuard::class)->assertPublic((string) $this->url);
        } catch (UnsafeUrlException $e) {
            $this->errors[] = ['message' => $e->getMessage(), 'code' => 0];
            logger()->warning('Refused to scrape URL', ['url' => $e->url, 'reason' => $e->reason]);

            return $this;
        }

        $request = $this->provider->requestFor((string) $this->url);

        if ($request === null) {
            $this->errors[] = ['message' => $this->provider->unsupportedUrlMessage(), 'code' => 0];

            return $this;
        }

        $cacheKey = $this->requestCacheKey();

        if ($this->useCache && is_string($cached = Cache::get($cacheKey))) {
            $this->body = $cached;

            return $this;
        }

        $body = $this->fetch($request);

        // Only a successful answer is cached, so the next scrape asks the API again.
        if ($body !== null) {
            $this->body = $body;

            if ($this->useCache) {
                Cache::put($cacheKey, $body, now()->addMinutes($this->cacheMinsTtl));
            }
        }

        return $this;
    }

    /**
     * The cache key: the provider key and a hash of the API request. Tracking
     * params on the product URL do not change it. It never holds the key.
     */
    public function requestCacheKey(): string
    {
        $request = $this->provider->requestFor((string) $this->url);

        return $this->getCacheKey($this->provider->key().':'.md5((string) json_encode($request)));
    }

    public function forgetPage(): void
    {
        Cache::forget($this->requestCacheKey());
    }

    public function getRequest(): PendingRequest
    {
        return $this->provider->request()
            ->acceptJson()
            ->connectTimeout($this->getConnectTimeout())
            ->timeout($this->getRequestTimeout())
            ->withOptions(['allow_redirects' => false]);
    }

    /**
     * One schema.org Product built from the provider's field map, or nothing when
     * the response has no title.
     */
    public function getSchemaOrg(): Collection
    {
        $data = json_decode($this->body, true);

        if (! is_array($data)) {
            return collect();
        }

        $fields = $this->provider->fieldMap();
        $title = $this->firstFilled($data, $fields['title']);

        if (blank($title)) {
            return collect();
        }

        return collect([[
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $title,
            'description' => $this->firstFilled($data, $fields['description'] ?? []),
            'image' => $this->firstFilled($data, $fields['image'] ?? []),
            'offers' => [
                '@type' => 'Offer',
                'price' => data_get($data, $fields['price']),
                'priceCurrency' => $this->firstFilled($data, $fields['currency'] ?? []),
                'availability' => $this->provider->isOutOfStock($data)
                    ? 'https://schema.org/OutOfStock'
                    : 'https://schema.org/InStock',
            ],
        ]]);
    }

    /**
     * Send the request. Returns the JSON body, or null and adds an error.
     *
     * @param  array{method: string, endpoint: string, query?: array<string, mixed>, json?: array<string, mixed>}  $request
     */
    protected function fetch(array $request): ?string
    {
        $pending = $this->getRequest();

        if (($request['query'] ?? []) !== []) {
            $pending = $pending->withQueryParameters($request['query']);
        }

        try {
            $response = $pending->send(
                strtoupper($request['method']),
                $request['endpoint'],
                array_key_exists('json', $request) ? ['json' => $request['json']] : []
            );
        } catch (Exception $e) {
            $reason = $this->hideSecrets($e->getMessage());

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

        if ($response->redirect() || ! $response->successful()) {
            $this->addApiError($response);

            return null;
        }

        if (! is_array($response->json())) {
            $this->errors[] = [
                'message' => __(':provider API response is not JSON', ['provider' => $this->provider->label()]),
                'code' => $response->status(),
                ScrapeUrl::PROVIDER_ERROR_KEY => true,
            ];
            logger()->error('Scraper provider response is not JSON', ['provider' => $this->provider->key()]);

            return null;
        }

        return $response->body();
    }

    protected function addApiError(Response $response): void
    {
        $this->errors[] = [
            'message' => $this->hideSecrets($this->provider->errorMessage($response, $this->errorDetail($response))),
            'code' => $response->status(),
            ScrapeUrl::PROVIDER_ERROR_KEY => true,
        ];
        logger()->error('Scraper provider API error', [
            'provider' => $this->provider->key(),
            'status' => $response->status(),
        ]);
    }

    /**
     * The error detail of a JSON error body. The secrets are removed before the
     * text is shortened, so a cut cannot leave part of a secret behind.
     */
    protected function errorDetail(Response $response): ?string
    {
        $json = $response->json();

        if (! is_array($json)) {
            return null;
        }

        foreach ($this->provider->errorDetailPaths() as $path) {
            $value = data_get($json, $path);

            if (is_string($value) && trim($value) !== '') {
                return Str::limit($this->hideSecrets(trim($value)), self::MAX_DETAIL_LENGTH);
            }
        }

        return null;
    }

    /**
     * The first filled value of one path or a list of paths.
     *
     * @param  array<array-key, mixed>  $data
     * @param  string|list<string>  $paths
     */
    protected function firstFilled(array $data, string|array $paths): mixed
    {
        foreach ((array) $paths as $path) {
            $value = data_get($data, $path);

            if (filled($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Remove the API key and the other secret settings from a text.
     */
    protected function hideSecrets(string $text): string
    {
        $secrets = [$this->provider->apiKey()];

        foreach ($this->provider->secretFields() as $field) {
            $secrets[] = $this->provider->setting($field);
        }

        return SecretSettingsHelper::redact($text, array_filter($secrets, is_string(...)));
    }
}
