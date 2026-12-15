<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Dto\PriceCacheDto;
use App\Dto\VariantFilterDto;
use App\Filament\Concerns\HasIgnoreShippingFields;
use App\Filament\Forms\UrlSettingsFields;
use App\Filament\Forms\VariantFilterFields;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Models\Url;
use App\Rules\StoreUrl;
use App\Services\Helpers\LinkHelper;
use Carbon\CarbonInterface;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class UrlsTableWidget extends BaseWidget
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading listings…');
    }

    use HasIgnoreShippingFields;

    public Model|Product|null $record = null;

    public function table(Table $table): Table
    {
        /** @var Product $product */
        $product = $this->record;

        // The table is built before an action runs, so a cell reads the cache of
        // the product it loaded with its row. A row edit then shows its new price.
        $cacheFor = fn (Url $record): ?PriceCacheDto => $record->product?->getPriceCache()
            ->first(fn (PriceCacheDto $cache): bool => $cache->getUrlId() === $record->id);

        return $table
            ->heading(__('Product URLs'))
            ->description(__('Changes to listings save straight away. Save changes applies to the other tabs.'))
            ->query(
                $product->urls()->with(['store', 'product'])->getQuery()
            )
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('store.name')
                            ->label(__('Store')),
                        TextColumn::make('url')
                            ->label(__('URL'))
                            ->color('gray')
                            ->formatStateUsing(fn (string $state): HtmlString => LinkHelper::externalLink($state)
                            ),
                    ]),
                    TextColumn::make('variant_label')
                        ->label(__('Variant'))
                        ->getStateUsing(fn (Url $record): ?string => $record->variantLabel())
                        ->grow(false)
                        ->badge()
                        ->icon('heroicon-m-tag')
                        ->color('gray'),
                    TextColumn::make('ignore_shipping')
                        ->label(__('Shipping'))
                        ->getStateUsing(fn (Url $record): ?string => $record->ignore_shipping ? __('No shipping') : null)
                        ->grow(false)
                        ->badge()
                        ->color('gray'),
                    TextColumn::make('price_factor')
                        ->label(__('Pack'))
                        ->getStateUsing(fn (Url $record): ?string => self::packLabel($record, $product))
                        ->grow(false)
                        ->badge()
                        ->color('gray'),
                    TextColumn::make('last_price')
                        ->label(__('Price'))
                        ->getStateUsing(fn (Url $record): ?string => $cacheFor($record)?->getPriceFormatted())
                        ->weight('bold')
                        ->grow(false),
                    TextColumn::make('check_status')
                        ->label(__('Status'))
                        ->getStateUsing(fn (Url $record): ?string => self::checkStatus($cacheFor($record), $record))
                        ->badge()
                        ->color(fn (Url $record): string => self::checkFailed($cacheFor($record), $record) ? 'warning' : 'gray')
                        ->icon(fn (Url $record): ?string => self::checkFailed($cacheFor($record), $record) ? 'heroicon-m-exclamation-triangle' : null)
                        ->grow(false),
                ]),

            ])
            ->recordActions([
                // One menu per row, as on the product page, so the row keeps one control.
                ActionGroup::make([
                    EditAction::make()
                        ->schema(fn (Url $record): array => [
                            TextInput::make('url')
                                ->label(__('URL'))
                                ->required()
                                ->rules(fn (Get $get): array => [StoreUrl::forVariant((array) $get('variant'))])
                                ->live(onBlur: true)
                                ->afterStateUpdated(VariantFilterFields::resetOnUrlChange()),
                            UrlSettingsFields::moreSettings([
                                UrlSettingsFields::priceFactor(),
                                VariantFilterFields::make(),
                                ...self::makeIgnoreShippingFields($record),
                            ]),
                        ])
                        ->databaseTransaction()
                        ->using(function (EditAction $action, Url $record, array $data): Url {
                            $variant = $data['variant'] ?? null;
                            $wasIgnoringShipping = self::prepareIgnoreShipping($record, $data);

                            // Validate/apply the URL change first so a failed change leaves
                            // nothing persisted (changeUrl fails closed) before price_factor.
                            // A new variant is applied with it, so the new page is scraped for
                            // it, and its stock is a fresh baseline rather than a stock change.
                            if (trim($data['url']) !== $record->url) {
                                $variantChanged = $record->variantDiffers($variant);
                                $record->variant = VariantFilterDto::fromArray($variant)?->toArray();

                                if (! $record->changeUrl($data['url'], silentStockChange: $variantChanged)) {
                                    $record->refresh();

                                    throw ValidationException::withMessages([
                                        'url' => __('Unable to resolve a store or price for this URL'),
                                    ]);
                                }
                            } elseif (! $record->changeVariant($variant)) {
                                // Nothing was changed. Keep the form open with the selection,
                                // rather than save the rest and report success.
                                self::notifyVariantNotFound();
                                $action->halt();
                            }

                            $record->syncStoredPricesForCurrentFactor((float) $data['price_factor']);

                            self::saveIgnoreShipping($record, $data, $wasIgnoringShipping);

                            return $record;
                        })
                        ->after(function (Url $record) {
                            Notification::make('url_updated')
                                ->title(__('URL updated'))
                                ->success()
                                ->send();
                        }),
                    DeleteAction::make()
                        ->label(__('Delete listing'))
                        ->modalHeading(fn (Url $record): string => $record->store?->name
                            ? __('Delete the :store listing?', ['store' => $record->store->name])
                            : __('Delete this listing?'))
                        ->modalDescription(function (Url $record): string {
                            $count = $record->prices()->count();

                            return trans_choice('Its :count recorded price is deleted too.|Its :count recorded prices are deleted too.', $count, ['count' => $count]);
                        })
                        ->modalSubmitActionLabel(__('Delete listing'))
                        ->successNotificationTitle(__('Listing deleted')),
                ])
                    ->label(__('Listing actions'))
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('gray')
                    ->tooltip(__('More actions'))
                    ->extraAttributes(['class' => 'pb-row-menu-trigger']),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    /**
     * "Pack of 10 tablets" for a listing sold in packs, or null for a single item.
     */
    public static function packLabel(Url $url, Product $product): ?string
    {
        $count = (float) ($url->price_factor ?? 1);

        if ($count <= 1) {
            return null;
        }

        $unit = trim((string) $product->unit_of_measure);

        return trim(__('Pack of :count :unit', ['count' => $count + 0, 'unit' => $unit]));
    }

    /**
     * The result of the last check, in words. A listing without a saved price
     * has no cache entry, so its own check result is used.
     */
    public static function checkStatus(?PriceCacheDto $cache, ?Url $url = null): ?string
    {
        if ($cache === null) {
            return $url?->last_check_failed ? __('Check failed') : __('Not checked yet');
        }

        $short = fn (?CarbonInterface $date): ?string => $date?->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true);

        if (self::checkFailed($cache)) {
            $priceAgo = $short($cache->getLastScrapeDate());

            return $priceAgo ? __('Check failed · last price :ago', ['ago' => $priceAgo]) : __('Check failed');
        }

        $ago = $short($cache->getLastCheckDate());
        $checked = $ago ? __('Checked :ago', ['ago' => $ago]) : __('Checked');

        return $cache->isUnavailable() ? __($cache->getStockStatusLabel()).' · '.$checked : $checked;
    }

    public static function checkFailed(?PriceCacheDto $cache, ?Url $url = null): bool
    {
        if ($cache === null) {
            return (bool) $url?->last_check_failed;
        }

        return ! $cache->isLastScrapeSuccessful() || $cache->isOverdue();
    }

    public static function notifyVariantNotFound(): void
    {
        Notification::make('variant_not_found')
            ->title(__('Variant not changed'))
            ->body(__('Its stock could not be found on the page. Check the variant values, or the store\'s variants strategy.'))
            ->warning()
            ->send();
    }
}
