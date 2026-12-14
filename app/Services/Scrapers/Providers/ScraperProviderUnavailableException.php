<?php

namespace App\Services\Scrapers\Providers;

use RuntimeException;

class ScraperProviderUnavailableException extends RuntimeException
{
    public static function notEnabled(string $key): self
    {
        return new self(__('Scraper provider ":key" is not enabled', ['key' => $key]));
    }

    public static function undecryptableSecret(string $label): self
    {
        return new self(__('The stored credentials of the scraper provider :provider could not be decrypted. Enter the API key again in the settings.', ['provider' => $label]));
    }
}
