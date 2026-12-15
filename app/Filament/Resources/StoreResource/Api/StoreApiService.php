<?php

namespace App\Filament\Resources\StoreResource\Api;

use App\Filament\Resources\StoreResource\Api\Handlers\CreateHandler;
use App\Filament\Resources\StoreResource\Api\Handlers\UpdateHandler;
use App\Filament\Resources\StoreResource\Api\Handlers\DeleteHandler;
use App\Filament\Resources\StoreResource\Api\Handlers\PaginationHandler;
use App\Filament\Resources\StoreResource\Api\Handlers\DetailHandler;
use App\Filament\Resources\StoreResource;
use Rupadana\ApiService\ApiService;

class StoreApiService extends ApiService
{
    protected static ?string $resource = StoreResource::class;

    public static function handlers(): array
    {
        return [
            CreateHandler::class,
            UpdateHandler::class,
            DeleteHandler::class,
            PaginationHandler::class,
            DetailHandler::class,
        ];
    }
}
