<?php

namespace Tests\Feature;

use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use Tests\TestCase;

class ItalianTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('Salva', __('Save', [], 'it'));
        $this->assertSame('3 offerte', trans_choice(':count listing|:count listings', 3, [], 'it'));
        $this->assertSame('1 giorno', trans_choice(':count day|:count days', 1, [], 'it'));
        $this->assertSame('7 giorni', trans_choice(':count day|:count days', 7, [], 'it'));
        $this->assertSame('Aggiungi etichetta', __('Add tag', [], 'it'));
    }

    public function test_filament_strings_use_the_bundled_italian_translation(): void
    {
        $this->assertSame('Sei sicuro di volerlo fare?', __('filament-actions::modal.confirmation', [], 'it'));
        $this->assertSame('Accedi', __('filament-panels::auth/pages/login.heading', [], 'it'));
    }

    /**
     * Filament builds these labels from the model name. The plural comes from
     * the English label, so the translated label gets no English plural ending.
     */
    public function test_resource_labels_are_translated(): void
    {
        app()->setLocale('en');

        $this->assertSame('product', ProductResource::getModelLabel());
        $this->assertSame('Log Messages', LogMessageResource::getNavigationLabel());

        app()->setLocale('it');

        $this->assertSame('prodotto', ProductResource::getModelLabel());
        $this->assertSame('prodotti', ProductResource::getPluralModelLabel());
        $this->assertSame('Prodotti', ProductResource::getNavigationLabel());
        $this->assertSame('Registro Eventi', LogMessageResource::getNavigationLabel());
        $this->assertSame('Fonti prodotti', ProductSourceResource::getNavigationLabel());
        $this->assertSame('Lettura pagine', StoreResource::getNavigationGroup());
    }

    public function test_enum_labels_are_translated(): void
    {
        app()->setLocale('en');

        $this->assertSame('Out of stock', StockStatus::OutOfStock->getLabel());

        app()->setLocale('it');

        $this->assertSame('Esaurito', StockStatus::OutOfStock->getLabel());
        $this->assertSame('Pubblicato', Statuses::Published->getLabel());
    }

    public function test_every_german_key_exists_in_italian(): void
    {
        $german = json_decode(file_get_contents(lang_path('de.json')), true);
        $italian = json_decode(file_get_contents(lang_path('it.json')), true);

        $this->assertSame([], array_values(array_diff(array_keys($german), array_keys($italian))));
    }
}
