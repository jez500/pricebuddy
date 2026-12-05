<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

trait HasScraperOptions
{
    /**
     * Parse key=value lines from `settings.scraper_service_settings`.
     *
     * @return Attribute<array<string, string|null>, never>
     */
    public function scraperOptions(): Attribute
    {
        return Attribute::make(
            get: function () {
                $raw = (string) data_get($this->settings, 'scraper_service_settings', '');

                return collect(preg_split('/\r\n|\r|\n/', $raw) ?: [])
                    ->filter(fn ($option) => ! empty($option) && Str::contains($option, '='))
                    ->mapWithKeys(function ($option) {
                        $parts = explode('=', $option, 2);

                        return [data_get($parts, 0) => data_get($parts, 1)];
                    })
                    ->toArray();
            }
        );
    }
}
