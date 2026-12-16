<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Dto\PriceCacheDto;
use App\Dto\VariantFilterDto;
use App\Filament\Concerns\HasIgnoreShippingFields;
use App\Filament\Forms\UrlSettingsFields;
use App\Filament\Forms\VariantFilterFields;
use App\Filament\Resources\ProductResource\Actions\AddUrlAction;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Models\Url;
use App\Rules\StoreUrl;
use Exception;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Illuminate\Database\Eloquent\Model;

class ProductUrlStats extends BaseWidget implements HasActions, HasForms
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading prices…');
    }

    use HasIgnoreShippingFields;
    use InteractsWithActions;
    use InteractsWithForms;

    protected static ?int $sort = 10;

    /**
     * The "Where to buy" table on the product Overview tab.
     *
     * @var view-string
     */
    protected string $view = 'filament.resources.product-resource.widgets.where-to-buy';

    public Model|Product|null $record = null;

    protected ?string $pollingInterval = null;

    /**
     * @var array<string, string>
     */
    protected $listeners = [
        PriceHistoryTable::UPDATED_EVENT => '$refresh',
    ];

    protected function getColumns(): int
    {
        return 1;
    }

    protected function getStats(): array
    {
        /** @var Product $product */
        $product = $this->record;

        $products = $product->getPriceCache()
            ->map(function (PriceCacheDto $cache, $idx) use ($product) {
                return ProductUrlStat::make(
                    '@ '.$cache->getStoreName().($idx === 0 ? ' (Lowest price)' : ''),
                    $cache->getUnitPriceFormatted()
                )->setPriceCache($idx, $cache, $product);
            })->values();

        return $products->toArray();
    }

    /**
     * Add URL in the "Where to buy" header. The page header has the same action.
     */
    public function addUrlAction(): Action
    {
        return AddUrlAction::make('addUrl')
            ->record($this->record)
            ->keyBindings(null);
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('Delete listing'))
            ->iconButton()
            ->tooltip(__('Delete listing'))
            ->size('sm')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation(true)
            ->modalHeading(function (array $arguments): string {
                $store = $this->findProductUrl($arguments['url'] ?? null)?->store?->name;

                return $store ? __('Delete the :store listing?', ['store' => $store]) : __('Delete this listing?');
            })
            ->modalDescription(function (array $arguments): string {
                $count = $this->findProductUrl($arguments['url'] ?? null)?->prices()->count() ?? 0;

                return trans_choice('Its :count recorded price is deleted too.|Its :count recorded prices are deleted too.', $count, ['count' => $count]);
            })
            ->modalSubmitActionLabel(__('Delete listing'))
            ->action(function ($arguments) {
                $url = $this->findProductUrl($arguments['url'] ?? null);
                if (! $url) {
                    Notification::make('deleted_url_missing')
                        ->title(__('Listing not found'))
                        ->danger()
                        ->send();

                    return null;
                }

                $backUrl = $url->product?->view_url;
                $url->delete();

                Notification::make('deleted_url')
                    ->title(__('Listing deleted'))
                    ->success()
                    ->send();

                if ($backUrl) {
                    return redirect($backUrl);
                }
            });
    }

    public function fetchAction(): Action
    {
        return Action::make('fetch')
            ->label(__('Check now'))
            ->iconButton()
            ->tooltip(__('Check now'))
            ->size('sm')
            ->color('gray')
            ->icon('heroicon-o-arrow-path')
            ->action(function ($arguments) {
                try {
                    $url = $this->findProductUrl($arguments['url'] ?? null);
                    if (! $url) {
                        return null;
                    }
                    $backUrl = $url->product?->view_url;

                    if ($url->updatePrice() === null) {
                        Notification::make('fetch_url_failed')
                            ->title($url->last_check_reason
                                ? __('The check failed. The price was outside this product\'s price range, so it was not saved.')
                                : __('The check failed. No price was found on the page.'))
                            ->warning()->send();
                    } else {
                        Notification::make('fetch_url')
                            ->title(__('Prices updated'))
                            ->success()->send();
                    }

                    if ($backUrl) {
                        return redirect($backUrl);
                    }
                } catch (Exception $e) {
                    Notification::make('festch_url_failed')
                        ->title(__('Couldn\'t fetch the product, refer to logs'))
                        ->danger()->send();
                }

            });
    }

    /**
     * One of this product's URLs. The id comes from the browser, so it is only looked up
     * among this product's URLs.
     */
    protected function findProductUrl(mixed $id): ?Url
    {
        /** @var ?Product $product */
        $product = $this->record;

        /** @var ?Url */
        return $id === null ? null : $product?->urls()->find($id);
    }

    public function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('Edit listing'))
            ->iconButton()
            ->tooltip(__('Edit listing'))
            ->size('sm')
            ->color('gray')
            ->icon('heroicon-o-pencil-square')
            ->modalSubmitActionLabel(__('Save'))
            ->databaseTransaction()
            ->fillForm(function ($arguments) {
                $url = $this->findProductUrl($arguments['url'] ?? null);

                if (! $url) {
                    return [];
                }

                return [
                    'url' => $url->url,
                    'price_factor' => $url->price_factor,
                    'variant' => $url->variant,
                    'ignore_shipping' => $url->ignore_shipping,
                ];
            })
            ->schema(fn (array $arguments): array => [
                TextInput::make('url')
                    ->label(__('URL'))
                    ->required()
                    ->rules(fn (Get $get): array => [StoreUrl::forVariant((array) $get('variant'))])
                    ->live(onBlur: true)
                    ->afterStateUpdated(VariantFilterFields::resetOnUrlChange()),
                UrlSettingsFields::moreSettings([
                    UrlSettingsFields::priceFactor(),
                    VariantFilterFields::make(),
                    ...self::makeIgnoreShippingFields($this->findProductUrl($arguments['url'] ?? null)),
                ]),
            ])
            ->action(function (Action $action, $arguments, $data) {
                $url = $this->findProductUrl($arguments['url'] ?? null);

                if (! $url) {
                    Notification::make('url_not_found')
                        ->title(__('URL not found on this product'))
                        ->danger()
                        ->send();

                    return;
                }

                $variant = $data['variant'] ?? null;
                $wasIgnoringShipping = self::prepareIgnoreShipping($url, $data);

                // A new variant is applied with a new URL, so the new page is scraped for
                // it, and its stock is a fresh baseline rather than a stock change.
                if (trim($data['url']) !== $url->url) {
                    $variantChanged = $url->variantDiffers($variant);
                    $url->variant = VariantFilterDto::fromArray($variant)?->toArray();

                    if (! $url->changeUrl($data['url'], silentStockChange: $variantChanged)) {
                        Notification::make('url_update_failed')
                            ->title(__('Unable to resolve a store or price for this URL'))
                            ->danger()
                            ->send();

                        // Keep the form open with the user's input.
                        $action->halt();
                    }
                } elseif (! $url->changeVariant($variant)) {
                    // Nothing was changed. Keep the form open with the selection, rather
                    // than save the rest and report success.
                    UrlsTableWidget::notifyVariantNotFound();
                    $action->halt();
                }

                $url->syncStoredPricesForCurrentFactor((float) $data['price_factor']);
                self::saveIgnoreShipping($url, $data, $wasIgnoringShipping);

                Notification::make('url_updated')
                    ->title(__('URL updated'))
                    ->success()
                    ->send();

                $backUrl = $url->product?->view_url;
                if ($backUrl) {
                    return redirect($backUrl);
                }
            });
    }

    public function viewAction(): Action
    {
        return Action::make('buy')
            ->size('sm')
            ->color('gray')
            ->icon('heroicon-o-shopping-bag')
            ->outlined(false)
            ->url(fn ($arguments) => $arguments['url']);
    }
}
