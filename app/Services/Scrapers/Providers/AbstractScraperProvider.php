<?php

namespace App\Services\Scrapers\Providers;

use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\SecretSettingsHelper;

abstract class AbstractScraperProvider implements ScraperProvider
{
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
        return (bool) $this->setting('enabled') && $this->isConfigured();
    }

    public function hasUndecryptableSecret(): bool
    {
        $stored = IntegrationHelper::getScraperProviderSettings($this->key());

        if (! data_get($stored, 'enabled')) {
            return false;
        }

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
        $settings = IntegrationHelper::getScraperProviderSettings($this->key());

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
}
