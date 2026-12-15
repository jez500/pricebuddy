<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Group;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\RichEditor;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\ProductSourceResource\Pages\ListProductSources;
use App\Filament\Resources\ProductSourceResource\Pages\CreateProductSource;
use App\Filament\Resources\ProductSourceResource\Pages\EditProductSource;
use App\Filament\Resources\ProductSourceResource\Pages\SearchProductSource;
use App\Enums\Icons;
use App\Enums\ProductSourceStatus;
use App\Enums\ProductSourceType;
use App\Filament\Actions\RowActionMenu;
use App\Filament\Concerns\HasScraperTrait;
use App\Filament\Resources\ProductSourceResource\Pages;
use App\Filament\Traits\HasTranslatedLabels;
use App\Models\ProductSource;
use App\Rules\ContainsSearchTermPlaceholder;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductSourceResource extends Resource
{
    use HasScraperTrait, HasTranslatedLabels;

    protected static ?string $model = ProductSource::class;

    protected static ?string $navigationLabel = 'Product sources';

    protected static string | \UnitEnum | null $navigationGroup = 'Scraping';

    protected static ?int $navigationSort = 60;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Basics'))->schema([
                    TextInput::make('name')
                        ->required()
                        ->hintIcon(Icons::Help->value, __('The name of the source, e.g. Deals-r-us, Amazon, etc.'))
                        ->maxLength(255),
                    TextInput::make('search_url')
                        ->required()
                        ->rules([new ContainsSearchTermPlaceholder])
                        ->hintIcon(Icons::Help->value, __('The URL to search for products, substitute :search_term for the search term')),
                    Select::make('type')
                        ->options(ProductSourceType::class)
                        ->hintIcon(Icons::Help->value, __('A deals site aggregates products from multiple sites, an online store sells products'))
                        ->required()
                        ->live(),
                    Select::make('store_id')
                        ->label(__('Associated Store'))
                        ->relationship('store', 'name')
                        ->visible(fn (Get $get) => $get('type') === ProductSourceType::OnlineStore->value)
                        ->hintIcon(Icons::Help->value, __('Link to existing store for scraping product pages')),
                    Select::make('status')
                        ->required()
                        ->options(ProductSourceStatus::class)
                        ->default(ProductSourceStatus::Active),
                    Select::make('weight')
                        ->label(__('Priority order'))
                        ->hintIcon(Icons::Help->value, __('The lower the number, the higher priority'))
                        ->default(0)
                        ->options(collect(range(-50, 50))->mapWithKeys(fn ($value) => [strval($value) => strval($value)])->all()),

                ])->columns(2)
                    ->description(__('A product source is a website that you can use to search for products'))
                    ->live(),

                Group::make([
                    Section::make(__('Search result item strategy'))->schema([
                        Group::make(self::makeStrategyInput('list_container'))->columns(2),
                    ])->description(__('Wrapper for a single search result')),
                    Section::make(__('Product title'))->schema([
                        Group::make(self::makeStrategyInput('product_title'))->columns(2),
                    ])->description(__('Title within the search result item')),
                    Section::make(__('Product url'))->schema([
                        Group::make(self::makeStrategyInput('product_url'))->columns(2),
                        Toggle::make('product_url.url_decode')
                            ->label(__('Decode URL'))
                            ->columns(2)
                            ->hintIcon(Icons::Help->value, __('Useful if the url is extracted url parameters'))
                            ->default(false),
                    ])->description(__('Product URL within the search result item')),
                ])
                    ->columnSpanFull()
                    ->label(__('Extraction strategy'))
                    ->statePath('extraction_strategy'),

                self::getScraperSettings(),

                Section::make(__('Notes'))->schema([
                    RichEditor::make('notes')
                        ->hiddenLabel(true),
                ])->description(__('Additional notes regarding this source and how to scrape its content')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->wrap()
                    ->label(__('Name'))
                    ->searchable()
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (ProductSource $record) => $record->type_label)
                    ->sortable(),
                TextColumn::make('store.name')
                    ->label(__('Store'))
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('user.name')
                    ->label(__('Owner'))
                    ->color('gray')
                    ->sortable()
                    ->visibleFrom('lg'),
            ])
            ->recordUrl(fn (ProductSource $record): string => self::getUrl('search', ['record' => $record]))
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status')
                    ->options(ProductSourceStatus::class),
                SelectFilter::make('type')
                    ->options(ProductSourceType::class),
            ])
            ->recordActions([
                RowActionMenu::make([
                    Action::make('search')
                        ->label(__('Search'))
                        ->icon('heroicon-o-magnifying-glass')
                        ->url(fn (ProductSource $record): string => self::getUrl('search', ['record' => $record])),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                $query->currentUser()->with(['store']);
            });
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductSources::route('/'),
            'create' => CreateProductSource::route('/create'),
            'edit' => EditProductSource::route('/{record}/edit'),
            'search' => SearchProductSource::route('/{record}/search/{search?}'),
        ];
    }
}
