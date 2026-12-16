<?php

namespace App\Filament\Resources\ProductSourceResource\Api;

use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\CreateHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\DeleteHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\DetailHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\PaginationHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\SearchAllHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\SearchHandler;
use App\Filament\Resources\ProductSourceResource\Api\Handlers\UpdateHandler;
use Rupadana\ApiService\ApiService;

class ProductSourceApiService extends ApiService
{
    protected static ?string $resource = ProductSourceResource::class;

    public static function handlers(): array
    {
        return [
            SearchAllHandler::class,
            CreateHandler::class,
            UpdateHandler::class,
            DeleteHandler::class,
            PaginationHandler::class,
            DetailHandler::class,
            SearchHandler::class,
        ];
    }
}
