<?php

namespace App\Filament\Plugins;

use App\Filament\Resources\ApiKeyResource;
use Filament\Panel;
use Rupadana\ApiService\ApiServicePlugin;

class ApiKeyPlugin extends ApiServicePlugin
{
    public function register(Panel $panel): void
    {
        $panel->resources([
            ApiKeyResource::class,
        ]);
    }

    /**
     * Find the API service of a resource.
     *
     * The resources use the Filament 3 folder layout, for example
     * `ProductResource\Api\ProductApiService`. The plugin only looks in the
     * Filament 4 layouts, so look in the Filament 3 layout first.
     */
    protected static function resolveApiServiceClass(string $resource): ?string
    {
        $resourceName = str($resource)->beforeLast('Resource')->explode('\\')->last();
        $apiServiceClass = $resource.'\\Api\\'.$resourceName.'ApiService';

        if (class_exists($apiServiceClass)) {
            return $apiServiceClass;
        }

        return parent::resolveApiServiceClass($resource);
    }
}
