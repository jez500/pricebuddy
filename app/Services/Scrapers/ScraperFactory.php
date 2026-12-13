<?php

namespace App\Services\Scrapers;

use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\Providers\ScraperProviderUnavailableException;
use Jez500\WebScraperForLaravel\WebScraperFactory;
use Jez500\WebScraperForLaravel\WebScraperInterface;

class ScraperFactory extends WebScraperFactory
{
    public function __construct(protected ScraperProviderRegistry $registry) {}

    public function driver(string $driver): WebScraperInterface
    {
        $provider = $this->registry->get($driver);

        if ($provider === null) {
            return parent::driver($driver);
        }

        if ($provider->hasUndecryptableSecret()) {
            throw ScraperProviderUnavailableException::undecryptableSecret($provider->label());
        }

        if (! $provider->isEnabled()) {
            throw ScraperProviderUnavailableException::notEnabled($driver);
        }

        return $provider->makeScraper();
    }
}
