<?php

use App\Models\ScraperProviderInstance;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Each saved provider block becomes an instance row. The row key and type are the
     * old block key, so stores that reference the key keep working. Secrets are
     * already ciphertext and are copied as they are. A block whose key already has a
     * row is skipped, so the migration is safe to run again.
     */
    public function up(): void
    {
        $services = SettingsHelper::getSetting('integrated_services', []);
        $services = is_array($services) ? $services : [];
        $blocks = $services['scraper_providers'] ?? [];
        $registry = app(ScraperProviderRegistry::class);

        foreach (is_array($blocks) ? $blocks : [] as $key => $block) {
            $type = $registry->type((string) $key);

            if ($type === null) {
                Log::warning('Skipped a scraper provider block of an unregistered type.', ['type' => $key]);

                continue;
            }

            if (ScraperProviderInstance::where('key', $key)->exists()) {
                continue;
            }

            $block = is_array($block) ? $block : [];
            $enabled = (bool) ($block['enabled'] ?? false);
            unset($block['enabled']);

            ScraperProviderInstance::create([
                'key' => $key,
                'type' => $key,
                'name' => $type->typeLabel(),
                'enabled' => $enabled,
                'settings' => $block,
            ]);
        }

        unset($services['scraper_providers']);
        SettingsHelper::setSetting('integrated_services', $services);
    }

    /**
     * The settings block is removed, so this data move cannot be reversed.
     */
    public function down(): void
    {
        //
    }
};
