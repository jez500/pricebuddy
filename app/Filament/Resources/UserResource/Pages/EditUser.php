<?php

namespace App\Filament\Resources\UserResource\Pages;

use Filament\Actions\DeleteAction;
use App\Enums\Icons;
use App\Filament\Resources\UserResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = UserResource::class;

    protected function formHeaderActions(): array
    {
        return [
            DeleteAction::make()->icon(Icons::Delete->value),
        ];
    }
}
