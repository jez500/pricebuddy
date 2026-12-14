<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;
use App\Models\ScraperProviderInstance;
use App\Services\Helpers\AffiliateHelper;
use App\Services\Helpers\SecretSettingsHelper;

abstract class AbstractScraperProvider implements ScraperProvider
{
    protected ?ScraperProviderInstance $instance = null;

    public function key(): string
    {
        return $this->instance->key ?? $this->typeKey();
    }

    public function label(): string
    {
        return $this->instance->name ?? $this->typeLabel();
    }

    public function instance(): ?ScraperProviderInstance
    {
        return $this->instance;
    }

    public function bindInstance(ScraperProviderInstance $instance): static
    {
        $this->instance = $instance;

        return $this;
    }

    public function metadata(): ProviderMetadata
    {
        $affiliates = AffiliateHelper::new();

        return new ProviderMetadata(
            kind: $this->kind(),
            cost: $this->cost(),
            returnsHtml: $this->returnsHtml(),
            sites: $this->sites(),
            features: $this->features(),
            docsUrl: $affiliates->parseProviderUrl($this->typeKey(), $this->docsUrl()),
            pricingUrl: $affiliates->parseProviderUrl($this->typeKey(), $this->pricingUrl()),
            signupUrl: $affiliates->parseProviderUrl($this->typeKey(), $this->signupUrl()),
            monogram: $this->monogram(),
            colour: $this->colour(),
        );
    }

    abstract protected function kind(): ScraperProviderKind;

    protected function cost(): ScraperProviderCost
    {
        return ScraperProviderCost::Paid;
    }

    /**
     * Brand names the type reads, null for any site.
     *
     * @return list<string>|null
     */
    protected function sites(): ?array
    {
        return null;
    }

    /**
     * Translated feature labels.
     *
     * @return list<string>
     */
    protected function features(): array
    {
        return [];
    }

    protected function docsUrl(): ?string
    {
        return null;
    }

    protected function pricingUrl(): ?string
    {
        return null;
    }

    protected function signupUrl(): ?string
    {
        return null;
    }

    /** Two capital letters for the catalogue logo tile. */
    abstract protected function monogram(): string;

    /** Hex colour of the catalogue logo tile. */
    abstract protected function colour(): string;

    public function summary(): ?string
    {
        return null;
    }

    public function secretFields(): array
    {
        return [];
    }

    public function storeOptionKeys(): array
    {
        return [];
    }

    public function supportsUrl(string $url): bool
    {
        return true;
    }

    public function isBilled(): bool
    {
        return true;
    }

    public function returnsHtml(): bool
    {
        return true;
    }

    public function returnsNumericPrice(): bool
    {
        return false;
    }

    public function requestTimeout(): ?int
    {
        return null;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->instance?->enabled && $this->isConfigured();
    }

    public function hasUndecryptableSecret(): bool
    {
        if (! $this->instance?->enabled) {
            return false;
        }

        $stored = $this->storedSettings();

        foreach ($this->secretFields() as $field) {
            $value = $stored[$field] ?? null;

            if (is_string($value) && filled($value) && SecretSettingsHelper::decrypt($value) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stored settings with secret fields decrypted.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = $this->storedSettings();

        foreach ($this->secretFields() as $field) {
            if (array_key_exists($field, $settings)) {
                $settings[$field] = SecretSettingsHelper::decrypt(
                    is_string($settings[$field]) ? $settings[$field] : null
                );
            }
        }

        return $settings;
    }

    public function setting(string $name, mixed $default = null): mixed
    {
        return data_get($this->settings(), $name, $default);
    }

    /**
     * The bound instance's raw settings, secrets still encrypted. Empty when no
     * instance is bound.
     *
     * @return array<string, mixed>
     */
    protected function storedSettings(): array
    {
        $settings = $this->instance?->settings;

        return is_array($settings) ? $settings : [];
    }
}
