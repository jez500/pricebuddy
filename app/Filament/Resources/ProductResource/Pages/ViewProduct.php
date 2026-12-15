<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Enums\Icons;
use App\Filament\Actions\BaseAction;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Actions\AddUrlAction;
use App\Filament\Resources\ProductResource\Actions\FetchAction;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable;
use App\Models\Product;
use App\Models\Tag;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

/**
 * @property Product $record
 */
class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.resources.product-resource.pages.view';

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
        // The thumbnail does not link, because it sits on the product page.
        $thumb = Blade::render(
            '<x-product-thumb :product="$product" size="lg" :link="false" class="pb-product-head__thumb" />',
            ['product' => $this->record],
        );

        return new HtmlString(sprintf(
            '<span class="pb-product-head">%s'
            .'<span class="max-w-3xl line-clamp-2 md:line-clamp-3" title="%s">%s</span></span>',
            trim($thumb),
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
        $card = ProductCardDto::for($this->record);
        $buyUrl = $card->latestPrice?->getUrl();

        return [
            AddUrlAction::make()->extraAttributes(['class' => 'pb-desktop-only']),
            FetchAction::make()->extraAttributes(['class' => 'pb-desktop-only']),
            $this->editProductAction('edit_product')->extraAttributes(['class' => 'pb-desktop-only']),
            // On a phone the header actions sit in a bar at the bottom of the screen.
            // The thumb zone goes to Buy. The admin actions go in a menu.
            Action::make('buy')
                ->label(__('Buy at :store', ['store' => $card->latestPrice?->getStoreName()]))
                ->icon('heroicon-m-arrow-top-right-on-square')
                ->iconPosition(IconPosition::After)
                ->color($card->isGoodToBuy ? 'primary' : 'gray')
                ->url($buyUrl, shouldOpenInNewTab: true)
                ->visible($buyUrl !== null)
                ->extraAttributes(['class' => 'pb-phone-only', 'rel' => 'noopener noreferrer']),
            ActionGroup::make([
                // The desktop actions keep the shortcuts, so one key press runs once.
                AddUrlAction::make('add_url_menu')->keyBindings(null),
                FetchAction::make('fetch_menu')->keyBindings(null),
                $this->editProductAction('edit_product_menu')->keyBindings(null),
            ])
                ->label(__('More'))
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button()
                ->dropdownPlacement('top-end')
                ->extraAttributes(['class' => 'pb-phone-only pb-phone-menu']),
        ];
    }

    private function editProductAction(string $name): BaseAction
    {
        return BaseAction::make($name)->icon(Icons::Edit->value)
            ->label(__('Edit'))
            ->resourceName('product')
            ->resourceUrl('edit', $this->record);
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
