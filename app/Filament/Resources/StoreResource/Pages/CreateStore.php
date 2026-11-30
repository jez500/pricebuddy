<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Resources\Pages\CreateRecord;

class CreateStore extends CreateRecord
{
    use HasPhoneFormBar;

    protected static string $resource = StoreResource::class;
}
