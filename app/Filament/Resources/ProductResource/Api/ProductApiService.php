<?php

namespace App\Filament\Resources\ProductResource\Api;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Api\Handlers\AddUrlsHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\CreateHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\DeleteHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\DetachTagHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\DeleteUrlHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\DetailHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\PaginationHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\SyncTagsHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\UpdateHandler;
use App\Filament\Resources\ProductResource\Api\Handlers\UpdateUrlHandler;
use Rupadana\ApiService\ApiService;

class ProductApiService extends ApiService
{
    protected static ?string $resource = ProductResource::class;

    public static function handlers(): array
    {
        return [
            CreateHandler::class,
            UpdateHandler::class,
            DeleteHandler::class,
            PaginationHandler::class,
            DetailHandler::class,
            AddUrlsHandler::class,
            UpdateUrlHandler::class,
            DeleteUrlHandler::class,
            SyncTagsHandler::class,
            DetachTagHandler::class,
        ];
    }
}
