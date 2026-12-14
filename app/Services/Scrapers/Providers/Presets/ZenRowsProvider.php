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
        return __('Each request is billed by :vendor. See the docs:', ['vendor' => 'ZenRows']).' https://docs.zenrows.com/universal-scraper-api/api-reference';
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
