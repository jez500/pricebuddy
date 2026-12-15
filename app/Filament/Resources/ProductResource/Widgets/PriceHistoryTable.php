<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use Filament\Actions\Contracts\HasActions;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Price;
use App\Models\Product;
use App\Models\Url;
use App\Models\User;
use App\Services\Insights\UnusualPrices;
use App\Services\PriceHistoryCleanup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Cancel;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Filament\Widgets\Widget;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * The raw price records of a product, with filters and deletion. Shown in the
 * "Price history" tab of the product page. The filters apply as the user changes them.
 *
 * @property \Filament\Schemas\Schema $filtersForm
 */
class PriceHistoryTable extends Widget implements HasForms, HasTable, HasActions
{
    use InteractsWithActions;
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading price history…');
    }

    use InteractsWithForms;
    use InteractsWithTable;

    /**
     * Sent after price records are deleted, so the rest of the product page can refresh.
     */
    public const string UPDATED_EVENT = 'price-history-updated';

    protected string $view = 'filament.resources.product-resource.widgets.price-history-table';

    protected int|string|array $columnSpan = 'full';

    public Product $product;

    /** @var array<string, mixed> */
    public array $pageFilters = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $appliedFilters = [];

    #[Locked]
    public bool $onlyChanges = false;

    #[Locked]
    public bool $onlyUnusual = false;

    #[Locked]
    public ?string $pendingDeletion = null;

    #[Locked]
    public int $pendingDeletionCount = 0;

    /**
     * The change of each price from the previous price of the same listing, for this request only.
     *
     * @var array<int, ?float>|null
     */
    protected ?array $priceChangeCache = null;

    /**
     * $unusualOnly comes from ?unusual=1 on the product page, so a link can open the
     * history with only the unusual prices.
     */
    public function mount(Product|int|string $record, bool $unusualOnly = false): void
    {
        $this->product = $record instanceof Product ? $record : Product::query()->findOrFail($record);
        Gate::authorize('update', $this->product);
        $this->filtersForm->fill();

        if ($unusualOnly && $this->hasUnusualPrices()) {
            // The table does not exist yet, so set the flag without applyFilters().
            $this->filtersForm->fill(['unusual_only' => true]);
            $this->onlyUnusual = true;
        }
    }

    public function getRecord(): Product
    {
        return $this->product;
    }

    protected function getForms(): array
    {
        return ['filtersForm'];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(['default' => 1, 'md' => 2])->components([
            Select::make('listing_id')->label(__('Listing'))
                ->options(fn (): array => $this->listingOptions())
                ->placeholder(__('All listings'))
                ->live()
                ->required(fn (Get $get): bool => app(PriceHistoryCleanup::class)->listingRequired([
                    'min_price' => $get('min_price'),
                    'max_price' => $get('max_price'),
                ], $this->getRecord())),
            ToggleButtons::make('range')->label(__('Dates'))
                ->options(['7d' => __('7 days'), '30d' => __('30 days'), 'all' => __('All'), 'custom' => __('Custom')])
                ->default('all')->inline()->grouped()->live()
                ->extraAttributes(['class' => 'pb-history__range'])
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if ($state !== 'custom') {
                        $set('from', null);
                        $set('until', null);
                    }
                }),
            DatePicker::make('from')->label(__('From date'))->native(false)->live()
                ->visible(fn (Get $get): bool => $get('range') === 'custom'),
            DatePicker::make('until')->label(__('Through date'))->native(false)->live()
                ->visible(fn (Get $get): bool => $get('range') === 'custom'),
            TextInput::make('min_price')->label(__('Minimum recorded price'))->numeric()->minValue(0)->live(debounce: 600)
                ->suffix(fn (Get $get): string => $this->listingCurrency($get('listing_id'))),
            TextInput::make('max_price')->label(__('Maximum recorded price'))->numeric()->minValue(0)->live(debounce: 600)
                ->suffix(fn (Get $get): string => $this->listingCurrency($get('listing_id'))),
            Toggle::make('changes_only')->label(__('Only show changes'))->live()
                ->helperText(__('This is slow if you have a large price history.')),
            Toggle::make('unusual_only')->label(__('Unusual prices only'))->live()
                ->helperText(__('Prices far from the usual range for a day or two. The meter leaves them out. They are often scrape errors. To keep a real price, set the price range in the product settings.'))
                ->visible(fn (): bool => $this->hasUnusualPrices()),
        ]);
    }

    /**
     * Apply the filters each time a field changes.
     */
    public function updatedFilters(): void
    {
        $this->applyFilters();
    }

    public function applyFilters(): void
    {
        Gate::authorize('update', $this->getRecord());
        try {
            $state = $this->filtersForm->getState();
            $this->onlyChanges = (bool) ($state['changes_only'] ?? false);
            $this->onlyUnusual = (bool) ($state['unusual_only'] ?? false);
            $this->appliedFilters = app(PriceHistoryCleanup::class)->validateFilters($this->withRange($state), $this->getRecord());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn ($messages, $key): array => [str_starts_with($key, 'filters.') ? $key : 'filters.'.$key => $messages])->all());
        }
        $this->deselectAllTableRecords();
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    public function clearFilters(): void
    {
        $this->filtersForm->fill();
        $this->appliedFilters = [];
        $this->onlyChanges = false;
        $this->onlyUnusual = false;
        $this->resetErrorBag();
        $this->deselectAllTableRecords();
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => app(PriceHistoryCleanup::class)->query($this->actor(), $this->getRecord(), $this->appliedFilters)
                ->when($this->onlyChanges, fn (Builder $query) => $query->whereKey($this->changedPriceIds()))
                ->when($this->onlyUnusual, fn (Builder $query) => $query->whereKey(UnusualPrices::for($this->getRecord())->priceIds()))
                ->with(['store', 'url']))
            ->defaultSort('id', 'desc')
            ->groups([
                Group::make('created_at')->label(__('Day'))->date()->collapsible()
                    ->orderQueryUsing(fn (Builder $query) => $query->orderBy('created_at', 'desc')),
            ])
            ->defaultGroup('created_at')
            ->groupingSettingsHidden()
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(__('No matching price records'))
            ->emptyStateIcon('heroicon-o-clock')
            ->emptyStateDescription(__('Future price checks will appear here. Clear the filters to see other records.'))
            ->columns([
                TextColumn::make('created_at')->label(__('Time'))->dateTime('H:i')->tooltip(fn (Price $record): string => $record->created_at->format('M j, Y H:i:s')),
                TextColumn::make('store.name')->label(__('Store'))->wrap()->placeholder(__('Unknown store')),
                TextColumn::make('url.url')->label(__('Listing'))->limit(45)->tooltip(fn (Price $record): ?string => $record->url?->url)->wrap(),
                TextColumn::make('store.currency')->label(__('Currency'))->placeholder(__('Unknown')),
                TextColumn::make('price')->label(__('Recorded price'))->alignEnd()->extraAttributes(['class' => 'tabular-nums'])
                    ->formatStateUsing(fn (Price $record): string => $this->formatPrice($record, 'price')),
                TextColumn::make('change')->label(__('Change'))->alignEnd()
                    ->state(fn (Price $record): ?float => $this->priceChanges()[$record->getKey()] ?? null)
                    ->formatStateUsing(fn (Price $record, float $state): string => $this->formatChange($record, $state))
                    ->placeholder('—')
                    ->extraAttributes(fn (Price $record): array => ['class' => 'tabular-nums '.$this->changeClass($this->priceChanges()[$record->getKey()] ?? null)]),
                TextColumn::make('unit_price')->label(__('Unit price'))->alignEnd()->extraAttributes(['class' => 'tabular-nums'])
                    ->formatStateUsing(fn (Price $record): string => $this->formatPrice($record, 'unit_price')),
            ])
            ->recordActions([
                Action::make('delete')->label(__('Delete'))->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->mountUsing(fn (Price $record) => $this->prepareDeletion([$record->getKey()]))
                    ->modalHeading(__('Delete price record?'))
                    ->modalDescription(__('This permanently removes the selected reading and recalculates the chart and statistics. The tracked URL is kept.'))
                    ->modalSubmitActionLabel(__('Delete record'))
                    ->action(fn () => $this->deleteConfirmed()),
            ])
            ->toolbarActions([
                BulkAction::make('delete')->label(__('Delete selected'))->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->fetchSelectedRecords(false)
                    ->mountUsing(fn (Collection $records) => $this->prepareDeletion($records->all()))
                    ->modalHeading(fn (): string => __('Delete :count price records?', ['count' => $this->pendingDeletionCount]))
                    ->modalDescription(__('This permanently removes only the confirmed records and recalculates the chart and statistics. Tracked URLs are kept.'))
                    ->modalSubmitActionLabel(__('Delete records'))
                    ->deselectRecordsAfterCompletion()
                    ->action(fn () => $this->deleteConfirmed()),
            ]);
    }

    /**
     * The change of prices from the previous price of the same listing. The first price
     * of a listing has no change, so its value is null. A listing that moved to another
     * store starts again, because the stores can use other currencies.
     *
     * "Only show changes" needs the change of every price, so it reads the whole price
     * history. Otherwise only the prices on the current page are read.
     *
     * @return array<int, ?float>
     */
    public function priceChanges(): array
    {
        return $this->priceChangeCache ??= $this->onlyChanges ? $this->allPriceChanges() : $this->pagePriceChanges();
    }

    /**
     * The change of each price on the current page. One query reads each price with
     * the price before it, through the index on url_id and created_at.
     *
     * @return array<int, ?float>
     */
    protected function pagePriceChanges(): array
    {
        $ids = collect($this->getTableRecords()->items())->map(fn (Price $price): int => (int) $price->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $previous = fn (string $column): QueryBuilder => DB::table('prices as previous')
            ->select("previous.{$column}")
            ->whereColumn('previous.url_id', 'prices.url_id')
            ->where(fn ($query) => $query->whereColumn('previous.created_at', '<', 'prices.created_at')
                ->orWhere(fn ($query) => $query->whereColumn('previous.created_at', 'prices.created_at')->whereColumn('previous.id', '<', 'prices.id')))
            ->orderByDesc('previous.created_at')->orderByDesc('previous.id')
            ->limit(1);

        $rows = DB::table('prices')->whereIn('id', $ids)
            ->select(['id', 'store_id', 'price'])
            ->selectSub($previous('price'), 'previous_price')
            ->selectSub($previous('store_id'), 'previous_store_id')
            ->get();

        $changes = [];
        foreach ($rows as $row) {
            $samePlace = $row->previous_price !== null && (int) $row->previous_store_id === (int) $row->store_id;
            $changes[(int) $row->id] = $samePlace ? round((float) $row->price - (float) $row->previous_price, 4) : null;
        }

        return $changes;
    }

    /**
     * The change of every price of the product. Reads the whole price history.
     *
     * @return array<int, ?float>
     */
    protected function allPriceChanges(): array
    {
        $rows = app(PriceHistoryCleanup::class)->query($this->actor(), $this->getRecord())
            ->toBase()->orderBy('url_id')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'url_id', 'store_id', 'price']);

        $changes = [];
        $previous = [];
        foreach ($rows as $row) {
            $price = (float) $row->price;
            $last = $previous[$row->url_id] ?? null;
            $changes[(int) $row->id] = $last !== null && $last['store'] === $row->store_id ? round($price - $last['price'], 4) : null;
            $previous[$row->url_id] = ['price' => $price, 'store' => $row->store_id];
        }

        return $changes;
    }

    /**
     * The first price of each listing, and each price that differs from the previous one.
     *
     * @return array<int, int>
     */
    protected function changedPriceIds(): array
    {
        return array_keys(array_filter($this->priceChanges(), fn (?float $change): bool => $change !== 0.0));
    }

    /**
     * Whether the meter leaves out unusual prices. The unusual toggle shows only then.
     */
    public function hasUnusualPrices(): bool
    {
        return UnusualPrices::for($this->getRecord())->exists();
    }

    /**
     * Prices of zero or less. A scrape error usually causes them.
     *
     * @return array<int, int>
     */
    public function suspectPriceIds(): array
    {
        return app(PriceHistoryCleanup::class)->query($this->actor(), $this->getRecord())
            ->where('price', '<=', 0)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Filter the table to the suspect prices of every listing and date, so the
     * user can select them all on one page and delete them.
     */
    public function showSuspectPrices(): void
    {
        $this->filtersForm->fill(['max_price' => 0]);
        $this->resetErrorBag();
        $this->applyFilters();
    }

    /**
     * Use the date range shortcut, unless the user chose custom dates.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function withRange(array $state): array
    {
        $days = match ($state['range'] ?? 'all') {
            '7d' => 7,
            '30d' => 30,
            default => null,
        };

        if ($days !== null) {
            $state['from'] = now()->subDays($days - 1)->toDateString();
            $state['until'] = null;
        }

        return $state;
    }

    protected function formatChange(Price $price, float $change): string
    {
        $sign = $change > 0 ? '+' : ($change < 0 ? '−' : '');
        $amount = $price->store
            ? Number::currency(abs($change), in: $price->store->currency, locale: $price->store->locale)
            : (string) abs($change);

        return $sign.$amount;
    }

    protected function changeClass(?float $change): string
    {
        return match (true) {
            $change === null, $change === 0.0 => 'pb-change',
            $change < 0 => 'pb-change pb-change--down',
            default => 'pb-change pb-change--up',
        };
    }

    /** @return array<int, string> */
    protected function listingOptions(): array
    {
        $options = [];
        foreach ($this->getRecord()->urls()->with('store')->get() as $url) {
            /** @var Url $url */
            if ($url->store) {
                $options[$url->getKey()] = $url->store->name.' ('.$url->store->currency.') — '.Str::limit($url->url, 80);
            }
        }

        return $options;
    }

    protected function listingCurrency(mixed $id): string
    {
        /** @var ?Url $url */
        $url = filled($id) ? $this->getRecord()->urls()->with('store')->whereKey($id)->first() : null;

        return $url?->store->currency ?? '';
    }

    protected function formatPrice(Price $price, string $field): string
    {
        if (! $price->store) {
            return (string) $price->{$field};
        }

        return Number::currency((float) $price->{$field}, in: $price->store->currency, locale: $price->store->locale);
    }

    /** @param array<int, int|string> $ids */
    protected function prepareDeletion(array $ids): void
    {
        $this->pendingDeletion = null;
        $this->pendingDeletionCount = 0;
        try {
            $this->pendingDeletion = app(PriceHistoryCleanup::class)->snapshot($this->actor(), $this->getRecord(), $ids);
            $this->pendingDeletionCount = count($ids);
        } catch (ValidationException $exception) {
            Notification::make()->title(__('Select the records again'))->body(collect($exception->errors())->flatten()->first())->danger()->send();
            throw new Cancel;
        }
    }

    protected function deleteConfirmed(): void
    {
        try {
            $count = app(PriceHistoryCleanup::class)->deleteSnapshot($this->actor(), $this->getRecord(), $this->pendingDeletion ?? '');
        } catch (ValidationException $exception) {
            Notification::make()->title(__('Select the records again'))->body(collect($exception->errors())->flatten()->first())->warning()->send();
            throw new Halt;
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title(__('Could not delete price records'))->body(__('Nothing was removed. Refresh the history and try again.'))->danger()->send();
            throw new Halt;
        }
        $this->pendingDeletion = null;
        $this->pendingDeletionCount = 0;
        $this->priceChangeCache = null;
        $this->product->refresh();
        UnusualPrices::forget($this->product);

        // Without unusual prices the toggle hides, so its filter turns off too.
        if ($this->onlyUnusual && ! $this->hasUnusualPrices()) {
            $this->pageFilters['unusual_only'] = false;
            $this->onlyUnusual = false;
        }

        $this->resetPage();
        $this->flushCachedTableRecords();
        $this->dispatch(self::UPDATED_EVENT);
        Notification::make()->title($count === 1 ? __('Price record deleted') : __(':count price records deleted', ['count' => $count]))->success()->send();
    }

    protected function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
