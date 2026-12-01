<?php

namespace App\Filament\Resources\LogMessageResource\Pages;

use App\Filament\Resources\LogMessageResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Resources\Pages\CreateRecord;

class CreateLogMessage extends CreateRecord
{
    use HasPhoneFormBar;

    protected static string $resource = LogMessageResource::class;
}
