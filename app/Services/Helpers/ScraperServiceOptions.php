<?php

namespace App\Services\Helpers;

use App\Enums\ScraperService;
use App\Models\Store;
use App\Models\User;
use App\Services\Scrapers\Providers\ScraperProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Closure;
use Filament\Support\Colors\Color;

/**
 * The scraper services a store can use: the built-in `http` and `api`, and the
 * registered scraper providers.
 */
class ScraperServiceOptions
{
    /**
     * Labels by value: `http`, `api` and every enabled provider. $current is added when
     * it is a registered provider that is not enabled, so a store keeps its value.
     *
     * @return array<string, string>
     */
    public static function options(?string $current = null): array
    {
        $options = self::builtInOptions();

        foreach (self::registry()->enabled() as $key => $provider) {
            $options[$key] = $provider->label();
        }

        $currentProvider = $current === null ? null : self::registry()->get($current);

        if ($currentProvider instanceof ScraperProvider && ! array_key_exists($current, $options)) {
            $options[$current] = __(':label (not enabled)', ['label' => $currentProvider->label()]);
        }

        return $options;
    }

    /**
     * Labels by value of the built-in services, `http` and `api`.
     *
     * @return array<string, string>
     */
    public static function builtInOptions(): array
    {
        $options = [];

        foreach (ScraperService::cases() as $service) {
            $options[$service->value] = $service->getLabel();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        $descriptions = [
            ScraperService::Http->value => __('Fast. Reads the HTML that the store sends. Use it for the JSON strategy'),
            ScraperService::Api->value => __('Slower. Loads the page in a browser, for pages that build their content with JavaScript'),
        ];

        foreach (self::registry()->all() as $key => $provider) {
            $descriptions[$key] = __(':type. :description', [
                'type' => $provider->typeLabel(),
                'description' => $provider->description(),
            ]);
        }

        return $descriptions;
    }

    /**
     * Every value validation accepts: `http`, `api` and every registered provider,
     * enabled or not.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return [...ScraperService::values(), ...self::providerKeys(self::registry()->all())];
    }

    /**
     * The scraper service an imported store gets. The built-in `http` and `api` are kept. A
     * provider key is kept only when this install has an instance with that key and the
     * type the export names, since the same key can be another provider on another install.
     * An old export names no type, so it keeps only an instance whose key is its type.
     * Anything else becomes `http`, so an import never lands on a paid provider by chance.
     */
    public static function resolveImported(mixed $key, mixed $type): string
    {
        if (! is_string($key)) {
            return ScraperService::Http->value;
        }

        if (in_array($key, ScraperService::values(), true)) {
            return $key;
        }

        $provider = self::registry()->get($key);

        if ($provider === null) {
            return ScraperService::Http->value;
        }

        $matches = is_string($type) ? $provider->typeKey() === $type : $provider->typeKey() === $key;

        return $matches ? $key : ScraperService::Http->value;
    }

    /**
     * Whether $service (a form state, so maybe a ScraperService case) is a registered provider.
     */
    public static function isProvider(mixed $service): bool
    {
        return is_string($service) && self::registry()->has($service);
    }

    /**
     * Whether $service is a provider that charges for each request.
     */
    public static function isBilled(?string $service): bool
    {
        return $service !== null && (self::registry()->get($service)?->isBilled() ?? false);
    }

    /**
     * The billed provider keys that $user cannot pick. Empty for an admin or no user,
     * see Store::canChangeBilledScraperService().
     *
     * @return list<string>
     */
    public static function disabledFor(?User $user): array
    {
        if (! $user instanceof User || $user->isAdmin()) {
            return [];
        }

        return self::providerKeys(array_filter(
            self::registry()->all(),
            fn (ScraperProvider $provider): bool => $provider->isBilled(),
        ));
    }

    /**
     * The keys of a provider map as strings. PHP stores a numeric string key, such
     * as "123", as an int.
     *
     * @param  array<array-key, ScraperProvider>  $providers
     * @return list<string>
     */
    protected static function providerKeys(array $providers): array
    {
        return array_map(strval(...), array_keys($providers));
    }

    /**
     * A validation rule: only an admin can move a store to or from a billed provider.
     * $saved is the store's saved value, or null for a new store.
     */
    public static function billedChangeRule(?string $saved): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($saved): void {
            if (Store::canChangeBilledScraperService() || $value === $saved) {
                return;
            }

            if (self::isBilled(is_string($value) ? $value : null) || self::isBilled($saved)) {
                $fail(__('Only an admin can change a paid scraper provider.'));
            }
        };
    }

    /**
     * A validation rule: only an admin can change the options of a store on a billed
     * provider, since options such as a premium proxy raise the cost of a request.
     * $savedService and $savedOptions are the store's saved values, and $service is
     * the requested service (the saved one when the request does not change it).
     * A value that is not a string or null is left to the field's type rule.
     */
    public static function billedOptionsChangeRule(?string $savedService, ?string $savedOptions, mixed $service): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($savedService, $savedOptions, $service): void {
            if (! is_string($value) && $value !== null) {
                return;
            }

            if (Store::canChangeBilledScraperService() || trim((string) $value) === trim((string) $savedOptions)) {
                return;
            }

            if (self::isBilled(is_string($service) ? $service : null) || self::isBilled($savedService)) {
                $fail(__('Only an admin can change the options of a paid scraper provider.'));
            }
        };
    }

    /**
     * Whether $user may scrape with $service without saving it, such as a test scrape.
     * A non-admin cannot use a billed provider, except $saved: the provider the store
     * already uses. An unknown value is never allowed.
     */
    public static function canScrapeWith(?User $user, mixed $service, ?string $saved = null): bool
    {
        if (! is_string($service) || ! in_array($service, self::values(), true)) {
            return false;
        }

        return $service === $saved || ! in_array($service, self::disabledFor($user), true);
    }

    /**
     * A validation rule: only an admin can scrape with a billed provider.
     */
    public static function billedUseRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $user = auth()->user();

            if (is_string($value) && in_array($value, self::disabledFor($user instanceof User ? $user : null), true)) {
                $fail(__('Only an admin can use a paid scraper provider.'));
            }
        };
    }

    /**
     * @return array<int|string, string>
     */
    public static function color(string $service): array
    {
        return ScraperService::tryFrom($service)?->getColor() ?? Color::Emerald;
    }

    protected static function registry(): ScraperProviderRegistry
    {
        return resolve(ScraperProviderRegistry::class);
    }
}
