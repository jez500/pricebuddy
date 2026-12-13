<?php

namespace App\Services\Scrapers\Providers;

use RuntimeException;

class ScraperProviderUnavailableException extends RuntimeException
{
    public static function notEnabled(string $key): self
    {
        return new self(__('Scraper provider ":key" is not enabled', ['key' => $key]));
    }
}
