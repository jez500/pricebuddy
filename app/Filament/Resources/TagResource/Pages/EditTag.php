<?php

namespace App\Filament\Resources\TagResource\Pages;

use Filament\Actions\DeleteAction;
use App\Filament\Resources\TagResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTag extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = TagResource::class;

    protected function formHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
