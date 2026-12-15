<?php

namespace Database\Factories;

use App\Models\ScraperProviderInstance;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ScraperProviderInstance>
 */
class ScraperProviderInstanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = 'custom_proxy';

        return [
            'type' => $type,
            'key' => $type.'_'.Str::lower(Str::random(8)),
            'name' => $this->faker->unique()->words(3, true),
            'enabled' => false,
            'settings' => null,
        ];
    }

    public function type(string $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'key' => $type.'_'.Str::lower(Str::random(8)),
        ]);
    }

    public function enabled(): static
    {
        return $this->state(fn (array $attributes) => ['enabled' => true]);
    }
}
