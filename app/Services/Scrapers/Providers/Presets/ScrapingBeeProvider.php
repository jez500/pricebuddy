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
        return __('Each request is billed by :vendor. See the docs:', ['vendor' => 'ScrapingBee']).' https://www.scrapingbee.com/documentation/';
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
