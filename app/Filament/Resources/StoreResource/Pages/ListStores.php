<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource\Actions\ImportStoreAction;
use App\Filament\Resources\StoreResource\Actions\CreateAction;
use App\Filament\Resources\StoreResource;
use Filament\Resources\Pages\ListRecords;

class ListStores extends ListRecords
{
    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportStoreAction::make(),
            CreateAction::make(),
        ];
    }
}
