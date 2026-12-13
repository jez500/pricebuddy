<?php

namespace App\Services\Scrapers\Providers;

use InvalidArgumentException;
use Jez500\WebScraperForLaravel\Enums\ScraperServicesEnum;

class ScraperProviderRegistry
{
    /** @var array<string, ScraperProvider> */
    protected array $providers = [];

    /**
     * @param  class-string<ScraperProvider>  $class
     */
    public function register(string $class): void
    {
        $provider = app($class);
        $key = $provider->key();

        if (in_array($key, ScraperServicesEnum::values(), true)) {
            throw new InvalidArgumentException("Scraper provider key \"{$key}\" is reserved");
        }

        if (isset($this->providers[$key])) {
            throw new InvalidArgumentException("Scraper provider key \"{$key}\" is already registered");
        }

        $this->providers[$key] = $provider;
    }

    /**
     * @return array<string, ScraperProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }

    public function get(string $key): ?ScraperProvider
    {
        return $this->providers[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->providers[$key]);
    }

    /**
     * @return array<string, ScraperProvider>
     */
    public function enabled(): array
    {
        return array_filter($this->providers, fn (ScraperProvider $provider) => $provider->isEnabled());
    }
}
