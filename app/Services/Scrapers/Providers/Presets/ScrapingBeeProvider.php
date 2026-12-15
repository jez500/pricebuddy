<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

/**
 * ScrapingBee as a fetch API provider.
 */
class ScrapingBeeProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'scrapingbee';
    }

    public function typeLabel(): string
    {
        return 'ScrapingBee';
    }

    public function description(): string
    {
        return __('Fetch pages through ScrapingBee, with optional JavaScript rendering and proxies.');
    }

    protected function monogram(): string
    {
        return 'SB';
    }

    protected function colour(): string
    {
        return '#CA8A04';
    }

    /** @return list<string> */
    protected function features(): array
    {
        return [__('JS rendering'), __('Premium proxies'), __('Country choice')];
    }

    protected function docsUrl(): ?string
    {
        return 'https://www.scrapingbee.com/documentation/';
    }

    protected function pricingUrl(): ?string
    {
        return 'https://www.scrapingbee.com/pricing/';
    }

    protected function signupUrl(): ?string
    {
        return 'https://app.scrapingbee.com/account/register';
    }

    public function endpoint(): string
    {
        return 'https://app.scrapingbee.com/api/v1';
    }

    public function extraParams(): array
    {
        return ['render_js' => 'false', 'transparent_status_code' => 'true'];
    }

    public function storeOptionKeys(): array
    {
        return ['render_js', 'premium_proxy', 'country_code'];
    }
}
