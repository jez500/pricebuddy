<?php

namespace App\Services\Scrapers\Providers;

use App\Models\ScraperProviderInstance;
use InvalidArgumentException;
use Jez500\WebScraperForLaravel\Enums\ScraperServicesEnum;

/**
 * The registered provider types, and the provider instances stored in the
 * database. get(), has(), all() and enabled() work on instance keys and return a
 * copy of the type bound to the instance. They read the table on each call, so
 * a change to an instance is seen at once.
 */
class ScraperProviderRegistry
{
    /** @var array<string, ScraperProvider> */
    protected array $types = [];

    /**
     * @param  class-string<ScraperProvider>  $class
     */
    public function register(string $class): void
    {
        $provider = app($class);
        $key = $provider->typeKey();

        if (in_array($key, ScraperServicesEnum::values(), true)) {
            throw new InvalidArgumentException("Scraper provider key \"{$key}\" is reserved");
        }

        if (isset($this->types[$key])) {
            throw new InvalidArgumentException("Scraper provider key \"{$key}\" is already registered");
        }

        $this->types[$key] = $provider;
    }

    /**
     * The registered provider types, unbound, by type key.
     *
     * @return array<string, ScraperProvider>
     */
    public function types(): array
    {
        return $this->types;
    }

    /**
     * The registered provider type, unbound.
     */
    public function type(string $typeKey): ?ScraperProvider
    {
        return $this->types[$typeKey] ?? null;
    }

    /**
     * Every instance of a registered type by instance key, sorted by name.
     *
     * @return array<string, ScraperProvider>
     */
    public function all(): array
    {
        $providers = [];

        $instances = ScraperProviderInstance::query()
            ->orderBy('name')
            ->orderBy('key')
            ->get();

        foreach ($instances as $instance) {
            $provider = $this->bind($instance);

            if ($provider !== null) {
                $providers[$instance->key] = $provider;
            }
        }

        return $providers;
    }

    /**
     * The instance with key $key, bound to its type. Null when no such instance
     * exists or its type is not registered.
     */
    public function get(string $key): ?ScraperProvider
    {
        // A built-in service such as `http` never binds, so it needs no query.
        if (in_array($key, ScraperServicesEnum::values(), true)) {
            return null;
        }

        $instance = ScraperProviderInstance::query()->where('key', $key)->first();

        return $instance === null ? null : $this->bind($instance);
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * The enabled and configured instances by instance key, sorted by name.
     *
     * @return array<string, ScraperProvider>
     */
    public function enabled(): array
    {
        return array_filter($this->all(), fn (ScraperProvider $provider): bool => $provider->isEnabled());
    }

    /**
     * A copy of the instance's type bound to the instance. Null when the type is
     * not registered, or the instance key is a built-in scraper service such as
     * `http`, which a provider must never replace.
     */
    protected function bind(ScraperProviderInstance $instance): ?ScraperProvider
    {
        $type = $this->types[$instance->type] ?? null;

        if ($type === null || in_array($instance->key, ScraperServicesEnum::values(), true)) {
            return null;
        }

        return (clone $type)->bindInstance($instance);
    }
}
