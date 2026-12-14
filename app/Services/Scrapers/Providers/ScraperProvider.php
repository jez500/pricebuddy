<?php

namespace App\Services\Scrapers\Providers;

use Filament\Forms\Components\Component;
use Jez500\WebScraperForLaravel\WebScraperInterface;

interface ScraperProvider
{
    public function key(): string;

    /** Translated display name. */
    public function label(): string;

    /** Translated description. */
    public function description(): string;

    /**
     * Form fields, state paths are relative to the provider's settings.
     *
     * @return array<int, Component>
     */
    public function settingsFields(): array;

    /**
     * Setting names that hold secrets.
     *
     * @return list<string>
     */
    public function secretFields(): array;

    /** Whether the required settings are filled. */
    public function isConfigured(): bool;

    /** Whether the toggle is on and the provider is configured. */
    public function isEnabled(): bool;

    /**
     * Whether the toggle is on but a stored secret cannot be decrypted, for example
     * after APP_KEY changed.
     */
    public function hasUndecryptableSecret(): bool;

    /**
     * Store option keys this provider accepts.
     *
     * @return list<string>
     */
    public function storeOptionKeys(): array;

    public function supportsUrl(string $url): bool;

    public function isBilled(): bool;

    public function returnsHtml(): bool;

    /**
     * Whether the price is a plain number such as "1299.99". ScrapeUrl then
     * passes it on as a float, so the store locale does not parse it.
     */
    public function returnsNumericPrice(): bool;

    /** Request timeout in seconds, null uses the app default. */
    public function requestTimeout(): ?int;

    public function makeScraper(): WebScraperInterface;
}
