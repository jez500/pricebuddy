<?php

namespace App\Services\Helpers;

use Illuminate\Support\Uri;

class AffiliateHelper
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('affiliates', []);
    }

    public static function new(): self
    {
        return resolve(static::class);
    }

    public function getSettingsFromUrl(Uri $uri): ?array
    {
        return once(function () use ($uri) {
            if ($this->getConfig('enabled', false) === false) {
                return null;
            }

            $host = str_starts_with($uri->host(), 'www.')
                ? substr($uri->host(), 4)
                : $uri->host();

            return collect($this->getConfig('sites'))
                ->filter(fn ($site) => in_array($host, $site['domains']))
                ->first();
        });
    }

    public function getConfig(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    public function parseUrl(string $url): string
    {
        $uri = Uri::of($url);

        $settings = $this->getSettingsFromUrl($uri);

        if ($settings === null || ! $settings['query_params']) {
            return $url;
        }

        $uri = $uri->withQueryIfMissing($settings['query_params']);

        return $uri->value();
    }

    /**
     * Get the affiliate settings of a scraper provider type, null when affiliates are off or the type has none.
     *
     * @return array{query_params?: array<string, string>}|null
     */
    public function getProviderSettings(string $typeKey): ?array
    {
        if ($this->getConfig('enabled', false) === false) {
            return null;
        }

        return $this->getConfig('providers.'.$typeKey);
    }

    /**
     * True when affiliates are on and the scraper provider type has affiliate query params.
     */
    public function hasProviderAffiliate(string $typeKey): bool
    {
        return ($this->getProviderSettings($typeKey)['query_params'] ?? []) !== [];
    }

    /**
     * Add the affiliate query params of a scraper provider type to one of its links.
     */
    public function parseProviderUrl(string $typeKey, ?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $queryParams = $this->getProviderSettings($typeKey)['query_params'] ?? [];

        if ($queryParams === []) {
            return $url;
        }

        return Uri::of($url)->withQueryIfMissing($queryParams)->value();
    }
}
