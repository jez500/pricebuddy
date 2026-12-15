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
        return __('Fetch pages through the Scrapfly scrape API, with anti-bot bypass.');
    }

    protected function monogram(): string
    {
        return 'SF';
    }

    protected function colour(): string
    {
        return '#2563EB';
    }

    /** @return list<string> */
    protected function features(): array
    {
        return [__('JS rendering'), __('Anti-bot bypass'), __('Country choice')];
    }

    protected function docsUrl(): ?string
    {
        return 'https://scrapfly.io/docs/scrape-api/getting-started';
    }

    protected function pricingUrl(): ?string
    {
        return 'https://scrapfly.io/pricing';
    }

    protected function signupUrl(): ?string
    {
        return 'https://scrapfly.io/register';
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
