<?php

namespace App\Filament\Resources;

use App\Enums\Icons;
use App\Enums\Statuses;
use App\Filament\Forms\UrlSettingsFields;
use App\Filament\Forms\VariantFilterFields;
use App\Filament\Resources\ProductResource\Actions\FetchBulkAction;
use App\Filament\Resources\ProductResource\Actions\PauseBulkAction;
use App\Filament\Resources\ProductResource\Actions\ResumeBulkAction;
use App\Filament\Resources\ProductResource\Api\Transformers\ProductTransformer;
use App\Filament\Resources\ProductResource\Columns\ProductCardColumn;
use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Resources\ProductResource\Widgets\UrlsTableWidget;
use App\Filament\Traits\FormHelperTrait;
use App\Models\Product;
use App\Models\Tag;
use App\Providers\Filament\AdminPanelProvider;
use App\Rules\StoreUrl;
use App\Services\Helpers\CurrencyHelper;
use Filament\Forms;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;

class ProductResource extends Resource
{
    use FormHelperTrait;

    protected static ?string $model = Product::class;

    protected static ?int $navigationSort = -1;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $groupRouteName = 'products';

    public const string API_GROUP = 'Products';

    /**
     * Per-product check frequency options (seconds => label).
     */
    public const REFRESH_INTERVALS = [
        300 => 'Every 5 minutes',
        600 => 'Every 10 minutes',
        900 => 'Every 15 minutes',
        1800 => 'Every 30 minutes',
        3600 => 'Every hour',
        7200 => 'Every 2 hours',
        14400 => 'Every 4 hours',
        21600 => 'Every 6 hours',
        43200 => 'Every 12 hours',
        86400 => 'Every 24 hours',
    ];

    public static function getApiTransformer()
    {
        return ProductTransformer::class;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema(fn ($livewire) => $livewire instanceof Pages\CreateProduct
                ? self::createForm($form)
                : self::editForm($form)
            );
    }

    public static function createForm(?Form $form = null, ?int $productId = null): array
    {
        $components = [];

        $components[] = TextInput::make('url')
            ->label('Product URL')
            ->hintIcon(Icons::Help->value, 'The URL of the product page. Its domain must match a store. Under More settings, PriceBuddy can also create a store')
            ->rules(fn (Get $get): array => [StoreUrl::forVariant((array) $get('variant'))])
            ->live(onBlur: true)
            ->afterStateUpdated(VariantFilterFields::resetOnUrlChange())
            ->columnSpanFull();

        if (is_null($productId)) {
            $components[] = Select::make('product_id')
                ->label('Add to an existing product')
                ->searchable(['title'])
                ->getSearchResultsUsing(fn (string $search): array => auth()->user()->products()->where('title', 'like', "%{$search}%")
                    ->limit(50)->pluck('title', 'id')
                    ->toArray()
                )
                ->hintIcon(Icons::Help->value, 'Leave empty to create a new product')
                ->nullable();
        }

        $components[] = self::createTagsSelect();

        $components[] = UrlSettingsFields::moreSettings([
            Forms\Components\Toggle::make('create_store')
                ->label('Create a store if none matches')
                ->hintIcon(Icons::Help->value, 'Work out the store settings from the page. This does not work for every store')
                ->default(true)
                ->columnSpanFull(),
            UrlSettingsFields::priceFactor(),
            VariantFilterFields::make(),
        ]);

        return [
            Forms\Components\Section::make(__('Product URL'))->schema($components)
                ->columns(2)
                ->description(__('PriceBuddy reads the title, price and image from the page. Each product and its URLs belong to your account.')),
        ];
    }

    /**
     * Tags multi-select for the create form. Unlike the edit form it does not use
     * `->relationship()` because CreateProduct::handleRecordCreation() persists tags
     * manually (merging onto existing products); the field just collects tag IDs.
     */
    protected static function createTagsSelect(): Select
    {
        return Select::make('tags')
            ->label('Tags')
            ->multiple()
            ->options(fn (): array => Tag::where('user_id', auth()->id())
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray()
            )
            ->searchable()
            ->preload()
            ->native(false)
            ->createOptionForm([
                TextInput::make('name')
                    ->label('Tag name')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        Tag::class,
                        'name',
                        modifyRuleUsing: fn ($rule) => $rule->where('user_id', auth()->id())
                    ),

                TextInput::make('weight')
                    ->label('Sort weight')
                    ->numeric()
                    ->default(0)
                    ->helperText(TagResource::getWeightHelperText()),

                Hidden::make('user_id')
                    ->default(auth()->id()),
            ])
            ->createOptionUsing(fn (array $data) => Tag::create($data)->id)
            ->placeholder('Search tags or create new...')
            ->noSearchResultsMessage('No tags found');
    }

    public static function editForm(Form $form): array
    {
        return [
            Forms\Components\Tabs::make('Product')
                ->persistTabInQueryString()
                ->columnSpanFull()
                ->tabs([
                    Forms\Components\Tabs\Tab::make('Product')
                        ->icon('heroicon-o-shopping-bag')
                        ->schema([
                            self::makeFormDescription('product', __('The name and image shown for this product.')),
                            Forms\Components\Group::make([
                                TextInput::make('title')
                                    ->label('Title')
                                    ->columnSpanFull(),

                                TextInput::make('image')
                                    ->label('Image URL')
                                    ->columnSpanFull(),

                                Select::make('tags')
                                    ->label('Tags')
                                    ->multiple()
                                    ->relationship(
                                        'tags',
                                        'name',
                                        modifyQueryUsing: fn (Builder $query) => $query->where('user_id', auth()->id())
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->native(false)
                                    ->createOptionForm([
                                        TextInput::make('name')
                                            ->label('Tag name')
                                            ->required()
                                            ->maxLength(255)
                                            ->unique(
                                                Tag::class,
                                                'name',
                                                ignoreRecord: true,
                                                modifyRuleUsing: fn ($rule) => $rule->where('user_id', auth()->id())
                                            ),

                                        TextInput::make('weight')
                                            ->label('Sort weight')
                                            ->numeric()
                                            ->default(0)
                                            ->helperText(TagResource::getWeightHelperText()),

                                        Hidden::make('user_id')
                                            ->default(auth()->id()),
                                    ])
                                    ->createOptionUsing(fn (array $data) => Tag::create($data)->id)
                                    ->getOptionLabelsUsing(fn (array $values): array => Tag::whereIn('id', $values)
                                        ->where('user_id', auth()->id())
                                        ->pluck('name', 'id')
                                        ->toArray()
                                    )
                                    ->placeholder('Search tags or create new...')
                                    ->noSearchResultsMessage('No tags found'),

                                TextInput::make('unit_of_measure')
                                    ->label('Sold as')
                                    ->placeholder('e.g. tablets, bags, 100g')
                                    ->maxLength(50)
                                    ->hintIcon(Icons::Help->value, 'The unit of the price factor, shown after it, for example "(2 tablets)"'),
                            ])->columns(2),
                        ]),

                    Forms\Components\Tabs\Tab::make('URLs')
                        ->icon('heroicon-o-link')
                        ->schema([
                            Forms\Components\Livewire::make(UrlsTableWidget::class)
                                ->key('product-urls'),
                        ]),

                    Forms\Components\Tabs\Tab::make('Alerts')
                        ->icon('heroicon-o-bell')
                        ->schema([
                            self::makeFormDescription('alerts', __('When to send you a notification. Choose how you get notifications in your account settings.')),
                            Forms\Components\Group::make([
                                TextInput::make('notify_price')
                                    ->label('Target price')
                                    ->nullable()
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix(CurrencyHelper::getSymbol())
                                    ->hintIcon(Icons::Help->value, 'Notify you when the price is at or below this amount'),

                                TextInput::make('notify_percent')
                                    ->label('Price drop')
                                    ->nullable()
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->suffix('%')
                                    ->hintIcon(Icons::Help->value, 'Notify you when the price is this percentage below the first price recorded'),

                                Forms\Components\Toggle::make('notify_in_stock')
                                    ->label('Back in stock')
                                    ->helperText('Notify you when a URL that was out of stock is available again.')
                                    ->columnSpanFull(),

                                Forms\Components\Toggle::make('notify_on_change')
                                    ->label('Any price change')
                                    ->helperText('Notify you each time a price goes up or down, also when the target price and price drop are not reached.')
                                    ->columnSpanFull(),
                            ])->columns(2),
                        ]),

                    Forms\Components\Tabs\Tab::make('Tracking')
                        ->icon('heroicon-o-clock')
                        ->schema([
                            self::makeFieldset('Price checks', __('When this product is checked for new prices.'), [
                                Select::make('status')
                                    ->options(Statuses::class)
                                    ->default(Statuses::Published)
                                    ->required()
                                    ->native(false)
                                    ->hintIcon(Icons::Help->value, 'Only published products are checked and shown on the dashboard'),

                                Select::make('refresh_interval')
                                    ->label('Check frequency')
                                    ->placeholder('Use the global schedule')
                                    ->options(self::REFRESH_INTERVALS)
                                    ->native(false)
                                    ->hintIcon(Icons::Help->value, 'Leave empty to use the global schedule. Some stores block very frequent checks'),

                                Forms\Components\Toggle::make('paused')
                                    ->label('Pause checks')
                                    ->helperText('Stop checking this product until you turn this off.')
                                    ->columnSpanFull(),
                            ]),

                            self::makeFieldset('Dashboard', __('How this product shows on the dashboard.'), [
                                Forms\Components\Toggle::make('favourite')
                                    ->label('Favourite')
                                    ->helperText('Show this product in the product groups on the dashboard.')
                                    ->default(true)
                                    ->columnSpanFull(),

                                Select::make('weight')
                                    ->label('Sort order')
                                    ->hintIcon(Icons::Help->value, 'Lower numbers show first')
                                    ->default('0')
                                    ->options(collect(range(-50, 50))->mapWithKeys(fn ($value) => [strval($value) => strval($value)])->all()),
                            ]),
                        ]),
                ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\Layout\Split::make([
                        Tables\Columns\ImageColumn::make('primary_image')
                            ->width(60)
                            ->height(60)
                            ->extraImgAttributes([
                                'class' => 'rounded-md p-1 bg-white mr-2',
                                'onerror' => "this.onerror=null;this.src='/images/placeholder.png';",
                            ])
                            ->label('Image')
                            ->url(fn ($record): string => $record->action_urls['view'])
                            ->grow(false),

                        Tables\Columns\Layout\Stack::make([
                            TextColumn::make('title')
                                ->searchable()
                                ->formatStateUsing(fn ($state): HtmlString => new HtmlString('<span title="'.$state.'">'.Str::limit($state, 50).'</span>'))
                                ->sortable()
                                ->weight(FontWeight::Bold)
                                ->extraAttributes(['class' => 'pr-4 min-w-40'])
                                ->url(fn (Product $record): string => $record->action_urls['view']),

                            Tables\Columns\ViewColumn::make('badges')
                                ->view('components.product-badges')
                                ->viewData(['attributes' => new ComponentAttributeBag(['class' => 'flex md:gap-3 flex-col md:flex-row'])]),

                            TextColumn::make('tags')
                                ->color(Color::Gray)
                                ->formatStateUsing(fn ($record): string => $record->tags->pluck('name')->join(', '))
                                ->label('Tags')
                                ->url(null)
                                ->grow(false)
                                ->extraAttributes(['class' => 'mt-2 text-xs']),
                        ]),
                    ])->extraAttributes(['class' => 'max-w-md mb-2']),

                    ProductCardColumn::make('product_card')
                        ->label('Detail'),
                ])->extraAttributes(['class' => 'w-full'])->from('sm'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(Statuses::class)
                    ->label('Status')
                    ->native(false),
                SelectFilter::make('lowest_in_period')
                    ->label('Current price is lowest in')
                    ->placeholder('All time')
                    ->options([
                        '7' => 'Last week',
                        '30' => 'Last month',
                        '90' => 'Last 90 days',
                        '365' => 'Last year',
                    ])
                    ->query(function (Builder $query, array $data): void {
                        if (! empty($data['value'])) {
                            $query->lowestPriceInDays($data['value']);
                        }
                    }),
                SelectFilter::make('tags')
                    ->relationship('tags', 'name')
                    ->label('Tags')
                    ->multiple()
                    ->native(false),
                Tables\Filters\TernaryFilter::make('paused')
                    ->label('Checking')
                    ->placeholder('All')
                    ->trueLabel('Paused only')
                    ->falseLabel('Active only'),
            ])
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FetchBulkAction::make(),
                    PauseBulkAction::make(),
                    ResumeBulkAction::make(),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                $query->currentUser()->with(['tags']);
            })
            ->recordUrl(null);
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
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
            'view' => Pages\ViewProduct::route('/{record}'),
        ];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->where('user_id', auth()->id());
    }

    /**
     * Send global-search (header) result clicks to the product's view page rather than
     * Filament's default (which prefers the edit page).
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    protected static function getAggregateTableColumn(string $method): TextColumn
    {
        return TextColumn::make($method.'_price')
            ->label(ucfirst($method))
            ->color(Color::Gray)
            ->formatStateUsing(fn (Product $record): string => strtoupper($method).' '.CurrencyHelper::toString($record->getPriceCacheAggregate($method)));
    }
}
