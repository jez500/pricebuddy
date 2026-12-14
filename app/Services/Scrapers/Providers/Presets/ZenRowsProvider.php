<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

/**
 * ZenRows as a fetch API provider.
 */
class ZenRowsProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'zenrows';
    }

    public function typeLabel(): string
    {
        return 'ZenRows';
    }

    public function description(): string
    {
        return __('Fetch pages through the ZenRows universal scraper API.');
    }

    protected function monogram(): string
    {
        return 'ZR';
    }

    protected function colour(): string
    {
        return '#7C3AED';
    }

    /** @return list<string> */
    protected function features(): array
    {
        return [__('JS rendering'), __('Premium proxies'), __('Country choice')];
    }

    protected function docsUrl(): ?string
    {
        return 'https://docs.zenrows.com/universal-scraper-api/api-reference';
    }

    protected function pricingUrl(): ?string
    {
        return 'https://www.zenrows.com/pricing';
    }

    protected function signupUrl(): ?string
    {
        return 'https://app.zenrows.com/register';
    }

    public function endpoint(): string
    {
        return 'https://api.zenrows.com/v1/';
    }

    public function auth(): array
    {
        return ['type' => 'query', 'param' => 'apikey'];
    }

    public function storeOptionKeys(): array
    {
        return ['js_render', 'premium_proxy', 'proxy_country'];
    }
}
