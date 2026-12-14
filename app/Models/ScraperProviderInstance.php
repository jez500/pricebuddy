<?php

namespace App\Models;

use Database\Factories\ScraperProviderInstanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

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
    /**
     * Create an instance of $type with the next free key. When a concurrent create
     * takes that key first, pick the next key and try again. Any other unique
     * violation, such as a duplicate name, is thrown at once.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createWithNextKey(string $type, array $attributes, int $attempts = 3): self
    {
        for ($attempt = 1; ; $attempt++) {
            $key = static::nextKeyFor($type);

            try {
                return static::query()->create([...$attributes, 'key' => $key, 'type' => $type]);
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= $attempts || ! static::query()->where('key', $key)->exists()) {
                    throw $exception;
                }
            }
        }
    }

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
