<?php

namespace App\Filament\Resources\ProductSourceResource\Pages;

use App\Filament\Resources\ProductSourceResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Resources\Pages\CreateRecord;

class CreateProductSource extends CreateRecord
{
    use HasPhoneFormBar;

    protected static string $resource = ProductSourceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('search', ['record' => $this->record]);
    }
}
