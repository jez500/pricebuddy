<?php

namespace App\Models;

use Database\Factories\ScraperProviderInstanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A named, configured instance of a scraper provider type.
 *
 * @property int $id
 * @property string $key
 * @property string $type
 * @property string $name
 * @property bool $enabled
 * @property array<string, mixed>|null $settings
 */
class ScraperProviderInstance extends Model
{
    /** @use HasFactory<ScraperProviderInstanceFactory> */
    use HasFactory;

    protected $fillable = [
        'key',
        'type',
        'name',
        'enabled',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'settings' => 'array',
        ];
    }

    /**
     * The first unused key for a type: the type itself, then type_2, type_3...
     */
    public static function nextKeyFor(string $type): string
    {
        $taken = static::query()->pluck('key')->all();

        if (! in_array($type, $taken, true)) {
            return $type;
        }

        $number = 2;
        while (in_array("{$type}_{$number}", $taken, true)) {
            $number++;
        }

        return "{$type}_{$number}";
    }

    /**
     * The number of stores that use this instance as their scraper service.
     */
    public function storeCount(): int
    {
        return Store::query()->where('settings->scraper_service', $this->key)->count();
    }
}
