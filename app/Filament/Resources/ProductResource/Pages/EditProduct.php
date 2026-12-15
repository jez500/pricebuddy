<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource\Actions\AddUrlAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Action;
use App\Enums\Icons;
use App\Filament\Actions\BaseAction;
use App\Filament\Resources\ProductResource;
use App\Filament\Traits\HasPhoneFormBar;
use App\Models\Product;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class EditProduct extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = ProductResource::class;

    /**
     * Scraped titles run long. The heading is clamped to two lines, as on the
     * product page, so it does not push the form down. The full title shows on hover.
     */
    public function getHeading(): string|Htmlable
    {
        /** @var Product $product */
        $product = $this->getRecord();

        return new HtmlString(sprintf(
            '<span class="max-w-3xl line-clamp-2" title="%s">%s</span>',
            e($product->title),
            e(__('Edit :title', ['title' => $product->title])),
        ));
    }

    protected function formHeaderActions(): array
    {
        return [
            AddUrlAction::make(),
            BaseAction::make('view')->icon(Icons::View->value)
                ->label(__('View'))
                ->resourceName('product')
                ->resourceUrl('view', $this->record),
            DeleteAction::make()->icon(Icons::Delete->value),
        ];
    }

    /**
     * The URLs tab embeds a table with its own modal forms inside the edit form.
     * The browser closes the edit form at the first nested </form>, so the Save
     * button is then outside it. The form attribute links the button to the edit
     * form by its id, so a click still submits it.
     */
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->formId('form');
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    protected function afterSave(): void
    {
        /** @var Product $product */
        $product = Product::find($this->record->getKey());

        $product->tags()->sync($this->data['tags']);
        $product->updatePriceCache();
        // The target tracker in the insights uses the alert price, so rebuild it too.
        $product->updateInsightsCache();
    }
}
