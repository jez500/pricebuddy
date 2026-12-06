<?php

namespace App\Services\Scrapers;

use App\Enums\ScraperService;
use Jez500\WebScraperForLaravel\WebScraperFactory;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * The package scraper factory, with the scrapers that PriceBuddy adds.
 * AppServiceProvider binds it as the WebScraper facade root.
 */
class ScraperFactory extends WebScraperFactory
{
    public function driver(string $driver): WebScraperInterface
    {
        return match ($driver) {
            ScraperService::WebRouter->value => resolve(WebRouterScraper::class),
            default => parent::driver($driver),
        };
    }
}
