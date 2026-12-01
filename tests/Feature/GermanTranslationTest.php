<?php

namespace Tests\Feature;

use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use Tests\TestCase;

class GermanTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('Speichern', __('Save', [], 'de'));
        $this->assertSame('3 Angebote', trans_choice(':count listing|:count listings', 3, [], 'de'));
    }

    public function test_filament_strings_use_the_informal_form(): void
    {
        $this->assertSame('Bist du sicher, dass du das tun möchtest?', __('filament-actions::modal.confirmation', [], 'de'));
        $this->assertSame('Wähle eine Option', __('filament-forms::components.select.placeholder', [], 'de'));
        $this->assertSame('Melde dich an.', __('filament-panels::pages/auth/login.heading', [], 'de'));
    }

    public function test_untouched_filament_strings_keep_their_translation(): void
    {
        $this->assertSame('Abbrechen', __('filament-actions::modal.actions.cancel.label', [], 'de'));
        $this->assertSame('Anmelden', __('filament-panels::pages/auth/login.title', [], 'de'));
    }

    /**
     * Filament builds these labels from the model name. The plural comes from
     * the English label, so the translated label gets no English plural ending.
     */
    public function test_resource_labels_are_translated(): void
    {
        $this->assertSame('product', ProductResource::getModelLabel());
        $this->assertSame('products', ProductResource::getPluralModelLabel());
        $this->assertSame('Log Messages', LogMessageResource::getNavigationLabel());
        $this->assertSame('Scraping', StoreResource::getNavigationGroup());

        app()->setLocale('de');

        $this->assertSame('Produkt', ProductResource::getModelLabel());
        $this->assertSame('Produkte', ProductResource::getPluralModelLabel());
        $this->assertSame('Produkte', ProductResource::getNavigationLabel());
        $this->assertSame('Protokolleinträge', LogMessageResource::getNavigationLabel());
        $this->assertSame('Produktquellen', ProductSourceResource::getNavigationLabel());
        $this->assertSame('Abruf', StoreResource::getNavigationGroup());
    }

    public function test_enum_labels_are_translated(): void
    {
        $this->assertSame('Out of stock', StockStatus::OutOfStock->getLabel());

        app()->setLocale('de');

        $this->assertSame('Nicht auf Lager', StockStatus::OutOfStock->getLabel());
        $this->assertSame('Veröffentlicht', Statuses::Published->getLabel());
    }
}
