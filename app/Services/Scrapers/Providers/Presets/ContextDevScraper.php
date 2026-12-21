<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Exceptions\UnsafeUrlException;
use App\Services\Scrapers\Providers\FetchApiScraper;
use App\Services\Scrapers\Providers\ScraperProviderUnavailableException;
use App\Services\Scrapers\PublicUrlGuard;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class ContextDevScraper extends FetchApiScraper
{
    private const int MAX_BYTES = 8 * 1024 * 1024;

    public function getRequest(): PendingRequest
    {
        return parent::getRequest()->withOptions([
            'decode_content' => false,
            'progress' => static fn (int $size, int $downloaded): bool => max($size, $downloaded) > self::MAX_BYTES,
        ]);
    }

    public function get(): static
    {
        if (! $this->provider->isEnabled()) {
            throw ScraperProviderUnavailableException::notEnabled($this->provider->key());
        }

        // A local scraper may allow private stores. Never send those URLs to a hosted service.
        $url = (string) $this->url;
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_USER) !== null
            || preg_match('/^(?:0x[a-f0-9]+|[0-9]+)(?:\.(?:0x[a-f0-9]+|[0-9]+))*\.?$/i', $host)) {
            $this->refuse(new UnsafeUrlException(UnsafeUrlException::REASON_INVALID, ''));

            return $this;
        }

        try {
            resolve(PublicUrlGuard::class)->assertPublic($url, false);
        } catch (UnsafeUrlException $e) {
            $this->refuse(new UnsafeUrlException($e->reason, ''));

            return $this;
        }

        return parent::get();
    }

    public function requestCacheKey(): string
    {
        return hash_hmac('sha256', parent::requestCacheKey(), (string) $this->provider->apiKey());
    }

    protected function readHtml(Response $response): ?string
    {
        if (! $response->ok() || strlen($response->body()) > self::MAX_BYTES
            || $response->json('success', true) !== true || $response->json('html.success') !== true) {
            return null;
        }

        $html = parent::readHtml($response);

        return $html !== null && trim($html) !== '' && ! str_contains($html, (string) $this->provider->apiKey()) ? $html : null;
    }
}
