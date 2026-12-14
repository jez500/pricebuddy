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
        return __('Fetch pages through ScraperAPI, with optional JavaScript rendering.');
    }

    protected function monogram(): string
    {
        return 'SA';
    }

    protected function colour(): string
    {
        return '#DB2777';
    }

    /** @return list<string> */
    protected function features(): array
    {
        return [__('JS rendering'), __('Country choice')];
    }

    protected function docsUrl(): ?string
    {
        return 'https://docs.scraperapi.com/';
    }

    protected function pricingUrl(): ?string
    {
        return 'https://www.scraperapi.com/pricing/';
    }

    protected function signupUrl(): ?string
    {
        return 'https://dashboard.scraperapi.com/signup';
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
