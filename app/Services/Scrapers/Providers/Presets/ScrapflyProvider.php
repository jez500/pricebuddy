<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

/**
 * Scrapfly as a fetch API provider.
 */
class ScrapflyProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'scrapfly';
    }

    public function typeLabel(): string
    {
        return 'Scrapfly';
    }

    public function description(): string
    {
        return __('Each request is billed by :vendor. See the docs:', ['vendor' => 'Scrapfly']).' https://scrapfly.io/docs/scrape-api/getting-started';
    }

    public function endpoint(): string
    {
        return 'https://api.scrapfly.io/scrape';
    }

    public function auth(): array
    {
        return ['type' => 'query', 'param' => 'key'];
    }

    public function responseFormat(): string
    {
        return 'json';
    }

    public function htmlPath(): ?string
    {
        return 'result.content';
    }

    public function targetStatus(): array
    {
        return ['type' => 'json', 'name' => 'result.status_code'];
    }

    public function storeOptionKeys(): array
    {
        return ['render_js', 'asp', 'country'];
    }
}
