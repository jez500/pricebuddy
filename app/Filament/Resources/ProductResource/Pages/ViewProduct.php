<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Enums\Icons;
use App\Filament\Actions\BaseAction;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable;
use App\Models\Product;
use App\Models\Tag;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

/**
 * @property Product $record
 */
class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    protected static string $view = 'filament.resources.product-resource.pages.view';

    public function getTitle(): string|Htmlable
    {
        return $this->record->title;
    }

    /**
     * Scraped titles run long, so clamp the heading to a couple of lines rather than letting
     * it push the header actions down the page. The full title stays available on hover.
     */
    public function getHeading(): string|Htmlable
    {
        return new HtmlString(sprintf(
            '<span class="pb-product-head"><span class="pb-product-head__thumb"><img src="%s" alt="" onerror="this.onerror=null;this.src=\'/images/placeholder.png\';"></span>'
            .'<span class="block max-w-3xl line-clamp-2 md:line-clamp-3" title="%s">%s</span></span>',
            e($this->record->primary_image),
            e($this->record->title),
            e($this->record->title),
        ));
    }

    /**
     * Tags, the number of listings and stores, and the last check time.
     */
    public function getSubheading(): string|Htmlable|null
    {
        $prices = $this->record->getPriceCache();
        $listings = $prices->count();
        $stores = $prices->map(fn (PriceCacheDto $price): ?int => $price->getStoreId())->filter()->unique()->count();
        $checkedAgo = ProductCardDto::fromProduct($this->record)->checkedAgo;

        $parts = [
            trans_choice(':count listing|:count listings', $listings, ['count' => $listings])
            .' '.trans_choice('at :count store|at :count stores', $stores, ['count' => $stores]),
        ];

        if ($checkedAgo) {
            $parts[] = __('Checked :ago', ['ago' => $checkedAgo]);
        }

        $tags = $this->record->tags
            ->map(fn (Tag $tag): string => '<span class="pb-pill pb-pill--tag">'.e($tag->name).'</span>')
            ->implode('');

        return new HtmlString('<span class="pb-product-sub">'.$tags.'<span>'.e(implode(' · ', $parts)).'</span></span>');
    }

    protected function getHeaderActions(): array
    {
        return [
            ProductResource\Actions\AddUrlAction::make(),
            ProductResource\Actions\FetchAction::make(),
            BaseAction::make('edit_product')->icon(Icons::Edit->value)
                ->label(__('Edit'))
                ->resourceName('product')
                ->resourceUrl('edit', $this->record),
        ];
    }

    /**
     * Price records were deleted in the "History" tab, so load the new price cache.
     */
    #[On(PriceHistoryTable::UPDATED_EVENT)]
    public function refreshPriceHistory(): void
    {
        $this->record->refresh();
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }
}
