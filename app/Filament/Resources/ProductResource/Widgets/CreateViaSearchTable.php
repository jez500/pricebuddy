<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Filament\Resources\ProductResource\Actions\AddSearchResultUrlBulkAction;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Models\ProductSource;
use App\Models\UrlResearch;
use App\Providers\Filament\AdminPanelProvider;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Helpers\LinkHelper;
use App\Services\SearchService;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class CreateViaSearchTable extends BaseWidget
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading search results…');
    }

    public const int DEFAULT_PAGINATION = 100;

    protected $listeners = [
        'updateCreateViaSearchTable' => 'reRenderTable',
        'emptyCreateViaSearchTable' => 'emptyRenderTable',
    ];

    public ?string $searchQuery = null;

    public ?string $searchPrefix = null;

    public array $filters = [];

    public ?Product $product = null;

    public ?ProductSource $productSource = null;

    public static function canView(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $headingQuery = $this->productSource
            ? $this->searchQuery
            : SearchService::getSearXngQuery($this->searchQuery ?? '', $this->searchPrefix);

        $query = UrlResearch::query()
            ->searchQuery($this->searchQuery, $this->productSource, $this->searchPrefix)
            ->orderByRaw('price IS NULL, price ASC')
            ->orderByDesc('store_id')
            ->orderByDesc('id');

        return $table
            ->heading(__('Search results for ":query"', ['query' => $headingQuery ?? '']))
            ->description($this->product
                ? __('Select the results you want to add to ":title"', ['title' => $this->product->title])
                : __('Select the results you want to add to a new product'))
            ->query($query)
            ->columns(self::tableColumns())
            ->recordClasses(fn (UrlResearch $record) => empty($record->price) ? 'opacity-50' : '')
            ->filters([
                Filter::make('min')
                    ->label(__('Min price'))
                    ->form([
                        TextInput::make('min_price')->numeric()->nullable()->placeholder('0')->default('0'),
                    ])
                    ->query(function (Builder $query, array $data): void {
                        $query->setFilters($data);
                    }),
                Filter::make('max')
                    ->label(__('Max price'))
                    ->form([
                        TextInput::make('max_price')->numeric()->nullable()->placeholder(__('No limit')),
                    ])
                    ->query(function (Builder $query, array $data): void {
                        $query->setFilters($data);
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->defaultPaginationPageOption(self::DEFAULT_PAGINATION)
            ->toolbarActions([
                AddSearchResultUrlBulkAction::make()->withSearchQuery($this->searchQuery)
                    ->withProduct($this->product),
            ])
            ->emptyStateHeading(fn () => __('No results found for ":query"', ['query' => $this->searchQuery]))
            ->emptyStateDescription(fn () => __('Unable to parse any prices from results'))
            ->checkIfRecordIsSelectableUsing(fn (UrlResearch $record): bool => ! empty($record->price));
    }

    public function reRenderTable(?string $searchQuery): void
    {
        $this->searchQuery = $searchQuery;

        $this->resetTable();
    }

    public function emptyRenderTable(): void
    {
        $this->searchQuery = null;

        $this->resetTable();
    }

    public static function tableColumns(): array
    {
        return [
            Split::make([

                Stack::make([
                    TextColumn::make('title')
                        ->label(__('Title'))
                        ->weight(FontWeight::Bold)
                        ->url(fn (UrlResearch $record) => $record->url),
                    TextColumn::make('url')
                        ->label(__('Url'))
                        ->color('gray')
                        ->formatStateUsing(fn (string $state): HtmlString => LinkHelper::externalLink($state)
                        ),
                ])->extraAttributes(['class' => 'w-xl']),

                Stack::make([

                    TextColumn::make('price')
                        ->label(__('Price'))
                        ->weight(FontWeight::Bold)
                        ->formatStateUsing(fn (?float $state, UrlResearch $record): HtmlString => new HtmlString(
                            e(empty($state) ? __('No price') : CurrencyHelper::toString($state, locale: $record->store?->locale, iso: $record->store?->currency))
                        ))
                        ->extraAttributes(['class' => 'md:text-right md:justify-end']),

                    TextColumn::make('store.name')
                        ->label(__('Store'))
                        ->color('gray')
                        ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(
                            e($state ?: __('Add store'))
                        ))
                        ->extraAttributes(['class' => 'md:text-right md:justify-end']),

                ])->extraAttributes(['class' => 'md:w-sm md:align-right md:pr-8'])->grow(false),

            ])->from('sm'),

        ];
    }

    public function refreshTable(): void
    {
        $this->flushCachedTableRecords();
        $this->resetTable();
    }
}
