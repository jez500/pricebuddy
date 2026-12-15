<?php

namespace App\Filament\Resources\ProductSourceResource\Pages;

use Filament\Actions\DeleteAction;
use App\Enums\Icons;
use App\Filament\Actions\BaseAction;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Traits\HasPhoneFormBar;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProductSource extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = ProductSourceResource::class;

    protected function formHeaderActions(): array
    {
        return [
            BaseAction::make('search')->icon(Icons::Search->value)
                ->resourceName('product-sources')
                ->resourceUrl('search', $this->record)
                ->label(__('Search')),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('search', ['record' => $this->record]);
    }
}
