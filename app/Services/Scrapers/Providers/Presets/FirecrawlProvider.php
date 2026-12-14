<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

/**
 * Firecrawl as a fetch API provider.
 */
class FirecrawlProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'firecrawl';
    }

    public function typeLabel(): string
    {
        return 'Firecrawl';
    }

    public function description(): string
    {
        return __('Each request is billed by :vendor. See the docs:', ['vendor' => 'Firecrawl']).' https://docs.firecrawl.dev/api-reference/endpoint/scrape';
    }

    public function endpoint(): string
    {
        return 'https://api.firecrawl.dev/v2/scrape';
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
        return ['formats' => ['rawHtml']];
    }

    public function responseFormat(): string
    {
        return 'json';
    }

    public function htmlPath(): ?string
    {
        return 'data.rawHtml';
    }

    public function targetStatus(): array
    {
        return ['type' => 'json', 'name' => 'data.metadata.statusCode'];
    }

    public function storeOptionKeys(): array
    {
        return ['location.country', 'proxy'];
    }
}
