<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

trait HasScraperOptions
{
    /**
     * Parse key=value lines from `settings.scraper_service_settings`.
     */
    public function scraperOptions(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $raw = (string) data_get($this->settings, 'scraper_service_settings', '');

                return collect(preg_split('/\r\n|\r|\n/', $raw) ?: [])
                    ->filter(fn (string $option): bool => $option !== '' && Str::contains($option, '='))
                    ->mapWithKeys(function (string $option): array {
                        [$key, $value] = explode('=', $option, 2);

                        return [$key => $value];
                    })
                    ->toArray();
            }
        );
    }
}
