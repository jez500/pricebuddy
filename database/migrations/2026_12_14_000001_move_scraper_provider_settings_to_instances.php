<?php

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Settings\AppSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Exceptions\SettingAlreadyExists;
use Spatie\LaravelSettings\Factories\SettingsRepositoryFactory;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;
use Spatie\LaravelSettings\SettingsCache;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;

return new class extends Migration
{
    /**
     * A saved provider block becomes an instance row when it is enabled, is
     * configured, holds a stored secret, or a store uses its key. The other blocks
     * were never set up and are dropped. The row key and type are the old block key,
     * so stores that reference the key keep working. Secrets are
     * already ciphertext and are copied as they are. Existing completed rows are
     * retained, while empty store placeholders are reconciled from the legacy block.
     *
     * A store that points at a type key gets a row even when no block was saved.
     */
    public function up(): void
    {
        $registry = app(ScraperProviderRegistry::class);
        // Read the configured repository directly so a stale cache snapshot cannot
        // create a placeholder or replace newer integration settings.
        $settingsRepository = SettingsRepositoryFactory::create(AppSettings::repository());
        $services = $settingsRepository->getPropertiesInGroup(AppSettings::group())['integrated_services'] ?? [];

        // Verify cache cleanup before any transfer writes. A cache failure must not
        // leave instance/settings changes committed on MySQL.
        $this->clearSettingsCache(checkAfterTransfer: false);

        DB::transaction(function () use ($registry, $services): void {
            if (is_array($services) && array_key_exists('scraper_providers', $services)) {
                $this->moveBlocks($registry, $services['scraper_providers']);
            }

            $this->createRowsForStoreTypeKeys($registry);

            if ($this->hasLegacyProviderBlock($services)) {
                try {
                    DB::transaction(fn () => app(SettingsMigrator::class)->add('app.public_url', ''));
                } catch (SettingAlreadyExists|QueryException $exception) {
                    $publicUrlExists = DB::table('settings')
                        ->where('group', 'app')
                        ->where('name', 'public_url')
                        ->exists();

                    if (! $publicUrlExists) {
                        throw $exception;
                    }
                }

                app(SettingsMigrator::class)->update(
                    'app.integrated_services',
                    function (mixed $currentServices): mixed {
                        if (is_array($currentServices)) {
                            unset($currentServices['scraper_providers']);
                        } elseif (is_object($currentServices)) {
                            unset($currentServices->scraper_providers);
                        }

                        return $currentServices;
                    },
                );
            }

            $this->verifyStoreProviderReferences($registry);
            $this->clearSettingsCache(checkAfterTransfer: true);
        });
    }

    protected function clearSettingsCache(bool $checkAfterTransfer = true): void
    {
        SettingsHelper::$settings = null;

        $repository = AppSettings::repository();
        $settingsCacheConfig = config("settings.repositories.{$repository}.cache")
            ?? config('settings.cache', []);
        $settingsCache = app(SettingsCacheFactory::class)->build($repository);
        $settingsCacheEnabled = $settingsCache->isEnabled();
        $cacheStore = $settingsCacheConfig['store'] ?? config('cache.default');
        $cacheConfig = config("cache.stores.{$cacheStore}", []);
        $cachedServices = null;

        app()->forgetScopedInstances();
        SettingsHelper::$settings = null;

        try {
            $cacheStoreExists = true;

            if (($cacheConfig['driver'] ?? null) === 'database') {
                $connection = $cacheConfig['connection'] ?? config('database.default');
                $table = $cacheConfig['table'] ?? 'cache';
                $cacheStoreExists = Schema::connection($connection)->hasTable($table);
            }

            if ($cacheStoreExists) {
                $settingsCache->clear();
            }

            // Check the persistent entry directly: clear() does not report whether
            // deleteMultiple() succeeded, and cache-disabled settings reads bypass it.
            $verificationCache = new SettingsCache(
                true,
                $settingsCacheConfig['store'] ?? null,
                $settingsCacheConfig['prefix'] ?? null,
                $settingsCacheConfig['ttl'] ?? null,
                $settingsCacheConfig['memo'] ?? false,
            );
            $cachedSettings = $cacheStoreExists
                ? $verificationCache->get(AppSettings::class)
                : null;
            $cachedServices = $cachedSettings?->integrated_services;
        } catch (Throwable $exception) {
            if ($settingsCacheEnabled) {
                throw new RuntimeException(
                    'Settings cache invalidation failed. '
                    .'Please check cache store permissions, clear the settings cache manually, '
                    .'and run the migration again.',
                    previous: $exception,
                );
            }

            Log::warning(
                'Could not verify settings-cache cleanup while settings caching is disabled; '
                .'clear it before re-enabling settings caching.',
                ['exception' => $exception::class],
            );
        }

        $settingsRepository = SettingsRepositoryFactory::create(AppSettings::repository());
        $integratedServices = $settingsRepository->getPropertiesInGroup(AppSettings::group())['integrated_services'] ?? [];

        if ($checkAfterTransfer && $this->hasLegacyProviderBlock($integratedServices)) {
            throw new RuntimeException(
                'The settings repository still contains the legacy scraper-provider settings. '
                .'Check the settings table and run the migration again.',
            );
        }

        if ($checkAfterTransfer && $this->hasLegacyProviderBlock($cachedServices)) {
            throw new RuntimeException(
                'Settings cache still contains the legacy scraper-provider settings. '
                .'Clear the settings cache manually and run the migration again.',
            );
        }
    }

    protected function hasLegacyProviderBlock(mixed $services): bool
    {
        return is_array($services)
            ? array_key_exists('scraper_providers', $services)
            : (is_object($services) && property_exists($services, 'scraper_providers'));
    }

    /**
     * Create a row for each saved block that was set up.
     */
    protected function moveBlocks(ScraperProviderRegistry $registry, mixed $blocks): void
    {

        foreach (is_array($blocks) ? $blocks : [] as $key => $block) {
            $type = $registry->type((string) $key);

            if ($type === null) {
                Log::warning('Skipped a scraper provider block of an unregistered type.', ['type' => $key]);

                continue;
            }

            $block = is_array($block) ? $block : [];
            $enabled = (bool) ($block['enabled'] ?? false);
            unset($block['enabled']);

            $configured = (clone $type)->bindInstance(new ScraperProviderInstance([
                'key' => $key,
                'type' => $key,
                'enabled' => $enabled,
                'settings' => $block,
            ]))->isConfigured();

            // A stored secret proves the block was set up, even when the current
            // APP_KEY cannot decrypt it and the type therefore looks unconfigured.
            $hasSecret = collect($type->secretFields())->contains(fn (string $field): bool => filled($block[$field] ?? null));

            if (! $enabled && ! $configured && ! $hasSecret && ! Store::query()->where('settings->scraper_service', $key)->exists()) {
                continue;
            }

            $attributes = [
                'key' => $key,
                'type' => $key,
                'name' => $type->typeLabel(),
                'enabled' => $enabled,
                'settings' => $block,
            ];
            $existing = ScraperProviderInstance::where('key', $key)->lockForUpdate()->first();

            if ($existing) {
                if (
                    $existing->type === $key
                    && $existing->name === $type->typeLabel()
                    && ! $existing->enabled
                    && empty($existing->settings)
                ) {
                    $existing->update($attributes);

                    continue;
                }

                if (
                    $existing->type === $attributes['type']
                    && $existing->name === $attributes['name']
                    && $existing->enabled === $attributes['enabled']
                    && ($existing->settings ?? []) == $attributes['settings']
                ) {
                    continue;
                }

                throw new RuntimeException(
                    "Scraper provider instance '{$key}' conflicts with its legacy settings. "
                    .'The migration did not overwrite either copy. Back up and compare both configurations, '
                    .'manually make the existing instance and legacy block match while preserving the intended values, '
                    .'then retry the migration.',
                );
            }

            ScraperProviderInstance::create($attributes);
        }
    }

    /**
     * A store that points at a type key with no saved block keeps its provider
     * through a disabled row with that key.
     */
    protected function createRowsForStoreTypeKeys(ScraperProviderRegistry $registry): void
    {
        $values = Store::query()->pluck('settings')
            ->map(fn ($settings) => is_array($settings) ? ($settings['scraper_service'] ?? null) : null)
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->unique();

        foreach ($values as $value) {
            $type = $registry->type($value);

            if ($type === null || ScraperProviderInstance::where('key', $value)->exists()) {
                continue;
            }

            ScraperProviderInstance::create([
                'key' => $value,
                'type' => $value,
                'name' => $type->typeLabel(),
                'enabled' => false,
                'settings' => [],
            ]);
        }
    }

    /**
     * The settings block is removed, so this data move cannot be reversed.
     */
    public function down(): void
    {
        //
    }

    protected function verifyStoreProviderReferences(ScraperProviderRegistry $registry): void
    {
        $values = Store::query()->pluck('settings')
            ->map(fn ($settings) => is_array($settings) ? ($settings['scraper_service'] ?? null) : null)
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->unique();

        foreach ($values as $value) {
            if ($registry->type($value) === null) {
                continue;
            }

            if (! ScraperProviderInstance::where('key', $value)->exists()) {
                throw new RuntimeException(
                    "Store scraper provider '{$value}' has no migrated provider instance. "
                    .'The migration did not commit the transfer; restore the provider settings and retry.',
                );
            }
        }
    }
};
