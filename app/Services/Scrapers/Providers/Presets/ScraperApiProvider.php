<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

/**
 * ScraperAPI as a fetch API provider.
 */
class ScraperApiProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'scraperapi';
    }

    public function typeLabel(): string
    {
        return 'ScraperAPI';
    }

    public function description(): string
    {
        return __('Each request is billed by :vendor. See the docs:', ['vendor' => 'ScraperAPI']).' https://docs.scraperapi.com/';
    }

    public function endpoint(): string
    {
        return 'https://api.scraperapi.com';
    }

    public function auth(): array
    {
        return ['type' => 'query', 'param' => 'api_key'];
    }

    public function storeOptionKeys(): array
    {
        return ['render', 'premium', 'country_code'];
    }
}
