<?php

namespace Tests\Feature;

use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use Tests\TestCase;

class FrenchTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('Enregistrer', __('Save', [], 'fr'));
        $this->assertSame('1 offre', trans_choice(':count listing|:count listings', 1, [], 'fr'));
        $this->assertSame('3 offres', trans_choice(':count listing|:count listings', 3, [], 'fr'));
    }

    public function test_deleted_prices_message_handles_zero(): void
    {
        $key = 'Its :count recorded price is deleted too.|Its :count recorded prices are deleted too.';

        $this->assertSame('Aucun prix relevé à supprimer.', trans_choice($key, 0, [], 'fr'));
        $this->assertSame('Son prix relevé est aussi supprimé.', trans_choice($key, 1, [], 'fr'));
        $this->assertSame('Ses 4 prix relevés sont aussi supprimés.', trans_choice($key, 4, [], 'fr'));
    }

    public function test_every_german_string_has_a_french_translation(): void
    {
        $german = json_decode(file_get_contents(lang_path('de.json')), true);
        $french = json_decode(file_get_contents(lang_path('fr.json')), true);

        $this->assertSame([], array_values(array_diff(array_keys($german), array_keys($french))));
    }

    public function test_filament_strings_use_filament_french(): void
    {
        $this->assertSame('Annuler', __('filament-actions::modal.actions.cancel.label', [], 'fr'));
    }

    public function test_resource_labels_are_translated(): void
    {
        app()->setLocale('fr');

        $this->assertSame('produit', ProductResource::getModelLabel());
        $this->assertSame('produits', ProductResource::getPluralModelLabel());
        $this->assertSame('Produits', ProductResource::getNavigationLabel());
        $this->assertSame('Journaux', LogMessageResource::getNavigationLabel());
        $this->assertSame('Sources de produits', ProductSourceResource::getNavigationLabel());
        $this->assertSame('Récupération', StoreResource::getNavigationGroup());
    }

    public function test_enum_labels_are_translated(): void
    {
        app()->setLocale('fr');

        $this->assertSame('En rupture de stock', StockStatus::OutOfStock->getLabel());
        $this->assertSame('Publié', Statuses::Published->getLabel());
    }
}
