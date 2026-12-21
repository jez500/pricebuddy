<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Context.dev as a fetch API provider.
 */
class ContextDevProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'contextdev';
    }

    public function typeLabel(): string
    {
        return 'Context.dev';
    }

    public function description(): string
    {
        return __('Send public product URLs to Context.dev to fetch fresh HTML.');
    }

    protected function monogram(): string
    {
        return 'CD';
    }

    protected function colour(): string
    {
        return '#166534';
    }

    protected function docsUrl(): ?string
    {
        return 'https://docs.context.dev/api-reference/web-scraping/scrape';
    }

    protected function signupUrl(): ?string
    {
        return 'https://www.context.dev/dashboard/api-keys';
    }

    public function endpoint(): string
    {
        return 'https://api.context.dev/v1/web/scrape';
    }

    public function method(): string
    {
        return 'POST';
    }

    public function requestFormat(): string
    {
        return 'json';
    }

    public function extraParams(): array
    {
        return ['formats.html' => true, 'maxAgeMs' => 0];
    }

    public function responseFormat(): string
    {
        return 'json';
    }

    public function htmlPath(): ?string
    {
        return 'html.data';
    }

    public function isConfigured(): bool
    {
        return preg_match('/\A[A-Za-z0-9._~+\/-]+=*\z/', (string) $this->apiKey()) === 1;
    }

    public function makeScraper(): WebScraperInterface
    {
        return new ContextDevScraper($this);
    }
}
