<?php

namespace App\Filament\Resources\LogMessageResource\Pages;

use Filament\Actions\DeleteAction;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditLogMessage extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = LogMessageResource::class;

    protected function formHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
