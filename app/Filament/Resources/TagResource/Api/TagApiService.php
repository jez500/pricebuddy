<?php

namespace App\Filament\Resources\TagResource\Api;

use App\Filament\Resources\TagResource\Api\Handlers\CreateHandler;
use App\Filament\Resources\TagResource\Api\Handlers\UpdateHandler;
use App\Filament\Resources\TagResource\Api\Handlers\DeleteHandler;
use App\Filament\Resources\TagResource\Api\Handlers\PaginationHandler;
use App\Filament\Resources\TagResource\Api\Handlers\DetailHandler;
use App\Filament\Resources\TagResource;
use Rupadana\ApiService\ApiService;

class TagApiService extends ApiService
{
    protected static ?string $resource = TagResource::class;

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
