<?php

namespace App\Filament\Resources;

use App\Dto\PriceAdjustmentsDto;
use App\Enums\AiFeature;
use App\Enums\Icons;
use App\Enums\ScraperService;
use App\Enums\ScraperStrategyType;
use App\Enums\StockStatus;
use App\Enums\VariantSourceType;
use App\Filament\Actions\RowActionMenu;
use App\Filament\Concerns\HasPastPricesFields;
use App\Filament\Concerns\HasScraperTrait;
use App\Filament\Pages\AppSettingsPage;
use App\Filament\Resources\StoreResource\Pages\CreateStore;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Filament\Traits\FormHelperTrait;
use App\Models\Store;
use App\Models\Url;
use App\Providers\Filament\AdminPanelProvider;
use App\Rules\StoreUrl;
use App\Services\Ai\StoreHints;
use App\Services\Helpers\IntegrationHelper;
use Carbon\CarbonInterface;
use Filament\Forms;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\View;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class StoreResource extends Resource
{
    use FormHelperTrait;
    use HasPastPricesFields;
    use HasScraperTrait;

    public const array DEFAULT_SELECTORS = [
        'title' => 'meta[property=og:title]|content',
        'price' => 'meta[property=og:price:amount]|content',
        'image' => 'meta[property=og:image]|content',
    ];

    public const string API_GROUP = 'Store';

    protected static ?string $model = Store::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Scraping';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Tabs::make('Store')
                    ->persistTabInQueryString()
                    ->contained(false)
                    ->columnSpanFull()
                    ->tabs([
                        Tabs\Tab::make('Store')
                            ->icon('heroicon-o-building-storefront')
                            ->schema(self::getStoreTab()),
                        Tabs\Tab::make('Product data')
                            ->icon('heroicon-o-document-magnifying-glass')
                            ->schema(self::getProductDataTab()),
                        Tabs\Tab::make('Stock & variants')
                            ->icon('heroicon-o-cube')
                            ->schema(self::getStockTab()),
                        Tabs\Tab::make('Price adjustments')
                            ->icon('heroicon-o-calculator')
                            ->schema(self::getPriceAdjustmentsTab()),
                        Tabs\Tab::make('Advanced')
                            ->icon('heroicon-o-wrench-screwdriver')
                            ->schema(self::getAdvancedTab()),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * Name, domains, region and notes.
     *
     * @return array<int, Component>
     */
    protected static function getStoreTab(): array
    {
        return [
            self::makeSection('Details', __('Stores are shared by all users. A product URL uses the store that matches its domain.'), [
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->columnSpanFull(),
                Forms\Components\Repeater::make('domains')
                    ->label('Domains')
                    ->helperText(__('Enter each domain without https://, for example example.com and www.example.com.'))
                    ->schema([
                        TextInput::make('domain')
                            ->hiddenLabel()
                            ->placeholder('example.com')
                            ->required(),
                    ])
                    ->addActionLabel(__('Add domain'))
                    ->required()
                    ->columnSpanFull(),
            ]),

            self::makeSection('Region', __('The locale and currency of the prices on this store\'s pages.'),
                AppSettingsPage::getLocaleFormFields('settings.locale_settings')),

            self::makeSection('Notes', __('Optional notes about this store, for example how to scrape its pages.'), [
                Forms\Components\RichEditor::make('notes')
                    ->hiddenLabel()
                    ->columnSpanFull(),
            ]),
        ];
    }

    /**
     * Where to find the title, price and image on a product page.
     *
     * @return array<int, Component>
     */
    protected static function getProductDataTab(): array
    {
        return [
            self::makeFormDescription('product-data', __('How to find each value on a product page. Use the Test button to check the settings on a real URL.')),
            self::makeStrategySection('title', 'Title', __('The product name.'), self::makeStrategyInput('title', self::DEFAULT_SELECTORS['title'])),
            self::makeStrategySection('price', 'Price', __('The current price. Text around the number, such as a currency symbol, is removed.'), self::makeStrategyInput('price', self::DEFAULT_SELECTORS['price'])),
            self::makeStrategySection('image', 'Image', __('The URL of the main product image.'), self::makeStrategyInput('image', self::DEFAULT_SELECTORS['image'])),
        ];
    }

    /**
     * Availability and variants.
     *
     * @return array<int, Component>
     */
    protected static function getStockTab(): array
    {
        // Text matching applies when text is read from the page, or from each variant's
        // availability path.
        $readsText = fn (Get $get, string $prefix = ''): bool => ($get($prefix.'availability.type') !== ScraperStrategyType::SchemaOrg->value
            && filled($get($prefix.'availability.value')))
            || filled($get($prefix.'variants.availability'));

        return [
            self::makeStrategySection('availability', 'Availability', __('Optional. Where the page shows if the product is in stock. Leave the value empty to treat every product as in stock.'), [
                ...self::makeStrategyInput('availability', required: false),
                Select::make('availability.match.default')
                    ->label('Default status')
                    ->options(StockStatus::class)
                    ->default(StockStatus::InStock->value)
                    ->afterStateHydrated(fn (Select $component, ?string $state) => $component->state($state ?? StockStatus::InStock->value))
                    ->required()
                    ->hintIcon(Icons::Help->value, 'The status when the text on the page matches none of the stock status text')
                    ->visible(fn (Get $get): bool => $readsText($get))
                    ->dehydratedWhenHidden(),
            ], [
                Toggle::make('settings.missing_price_out_of_stock')
                    ->label('Treat a missing price as out of stock')
                    ->helperText('For stores that remove the price when a product is out of stock, such as Amazon. A page with a title but no price is then out of stock, not a failed scrape. A broken price selector also looks like out of stock.')
                    ->columnSpanFull(),
            ]),

            self::makeSection('Stock status text', __('Map text on the page to a stock status. The first match wins.'), [
                Forms\Components\Group::make(
                    collect(StockStatus::nonInStockCases())->map(
                        fn (StockStatus $status) => Forms\Components\Group::make([
                            Select::make('availability.match.'.$status->value.'.type')
                                ->label('Match')
                                ->options([
                                    'match' => 'Exact text',
                                    'regex' => 'Regex',
                                ])
                                ->default('match')
                                ->afterStateHydrated(fn (Select $component, ?string $state) => $component->state($state ?? 'match'))
                                ->required(),
                            TextInput::make('availability.match.'.$status->value.'.value')
                                ->label($status->getLabel())
                                ->hintIcon($status->getIcon(), 'The product is "'.$status->getLabel().'" when the text matches this value'),
                        ])->columns(2)
                    )->toArray()
                )
                    ->statePath('scrape_strategy')
                    ->columnSpanFull(),
            ])
                ->visible(fn (Get $get): bool => $readsText($get, 'scrape_strategy.'))
                // Keep saved values while the availability value is empty.
                ->dehydratedWhenHidden(),

            self::variantStrategySection(),
        ];
    }

    /**
     * A fieldset with the strategy fields for one value, saved under scrape_strategy.
     *
     * @param  array<int, Component>  $fields  strategy fields, relative to scrape_strategy
     * @param  array<int, Component>  $extra  other fields, relative to the form
     */
    protected static function makeStrategySection(string $key, string $label, string $description, array $fields, array $extra = []): Section
    {
        return self::makeSection($label, $description, [
            Forms\Components\Group::make($fields)
                ->statePath('scrape_strategy')
                ->columns(2)
                ->columnSpanFull(),
            ...$extra,
        ])->key($key.'-strategy');
    }

    /**
     * Scraper service, cookies and AI.
     *
     * @return array<int, Component>
     */
    protected static function getAdvancedTab(): array
    {
        return [
            self::makeSection('Scraper', __('How pages from this store are downloaded.'), [
                ...self::getScraperSettingsFields(),

                Forms\Components\Textarea::make('settings.ai_hints')
                    ->label(__('AI hints'))
                    ->helperText(__('Short plain-text hints that AI gets with the page when it finds a price or repairs these settings. Your Notes stay private.'))
                    ->placeholder(__('The first price is the current price. The second price is the old price.'))
                    ->rows(3)
                    ->maxLength(StoreHints::MAX_LENGTH)
                    ->hidden(fn (): bool => ! IntegrationHelper::isFeatureEnabled(AiFeature::Extraction) && ! IntegrationHelper::isFeatureEnabled(AiFeature::Healing))
                    ->columnSpanFull(),
            ], columns: 1),

            self::makeSection('Cookies', __('Optional. Cookies to send with each request, for example to select a region or accept a consent banner.'), [
                TextInput::make('cookies')
                    ->hiddenLabel()
                    ->placeholder('cookie1=value; cookie2=value')
                    ->columnSpanFull(),
            ]),
        ];
    }

    /**
     * Where this store lists product variants (sizes, colours, screen sizes, ...). Only
     * used by product URLs that track a variant. Left empty, Schema.org is used.
     */
    public static function variantStrategySection(): Section
    {
        $type = fn (Get $get): ?VariantSourceType => VariantSourceType::tryFrom((string) $get('variants.type'));
        $isJson = fn (Get $get): bool => (bool) $type($get)?->isJson();
        $isDom = fn (Get $get): bool => $type($get) === VariantSourceType::Dom;

        return self::makeSection('Variants', __('Optional. Where the page lists sizes, colours and other variants. Only used by product URLs that track a variant. Leave the type empty to read Schema.org data.'), [
            Forms\Components\Group::make([
                Select::make('variants.type')
                    ->label('Type')
                    ->options(VariantSourceType::class)
                    ->placeholder('Schema.org (automatic)')
                    ->hintIcon(Icons::Help->value, fn (Get $get): string => $type($get)?->getDescription()
                        ?? 'Read variants from Schema.org ProductGroup/hasVariant or a list of offers.')
                    ->live(),
                TextInput::make('variants.value')
                    ->label(fn (Get $get): string => match ($type($get)) {
                        VariantSourceType::Regex => 'Regex',
                        VariantSourceType::Dom => 'Variant element selector',
                        default => 'JSON selector',
                    })
                    ->placeholder(fn (Get $get): string => match ($type($get)) {
                        VariantSourceType::Regex => 'var product = (\{.*?\});',
                        VariantSourceType::Dom => '.size-selector button',
                        default => 'script#__NEXT_DATA__',
                    })
                    ->hintIcon(Icons::Help->value, fn (Get $get): string => $isDom($get)
                        ? 'CSS selector matching one element per variant'
                        : 'Where the JSON is. A selector can use |attribute, eg form.variations_form|data-product_variations')
                    ->required(fn (Get $get): bool => $isDom($get) || in_array($type($get), [VariantSourceType::Selector, VariantSourceType::Regex], true))
                    ->visible(fn (Get $get): bool => $isDom($get) || in_array($type($get), [VariantSourceType::Selector, VariantSourceType::Regex], true)),
                TextInput::make('variants.path')
                    ->label('Variants path')
                    ->placeholder('props.pageProps.product.variants')
                    ->hintIcon(Icons::Help->value, 'Dot path to the list of variants in the JSON. Leave empty if the JSON is the list')
                    ->visible($isJson),
                Forms\Components\TagsInput::make('variants.options')
                    ->label(fn (Get $get): string => $isDom($get) ? 'Label selector' : 'Option paths')
                    ->placeholder(fn (Get $get): string => $isDom($get) ? '|data-size' : 'options.*.value.*.label')
                    ->hintIcon(Icons::Help->value, fn (Get $get): string => $isDom($get)
                        ? 'Optional selector or |attribute inside the variant element for its label. Empty uses the element text'
                        : 'Dot paths inside each variant to its option values, eg size and colour. Use * for lists')
                    ->visible(fn (Get $get): bool => $isJson($get) || $isDom($get)),
                TextInput::make('variants.availability')
                    ->label('Availability path')
                    ->placeholder('inventory.isInStock')
                    ->hintIcon(Icons::Help->value, 'Dot path inside each variant to its stock: true/false, a count, schema.org availability or text matched by the availability strategy')
                    // The stock status text fields show when this has a value.
                    ->live(onBlur: true)
                    ->visible($isJson),
                TextInput::make('variants.out_of_stock')
                    ->label('Out of stock when')
                    ->placeholder('[disabled], .is-sold-out or |aria-disabled')
                    ->hintIcon(Icons::Help->value, 'A selector the variant element (or a child) matches, or an |attribute it has, when it is out of stock')
                    ->visible($isDom),
                TextInput::make('variants.price')
                    ->label('Price')
                    ->placeholder(fn (Get $get): string => $isDom($get) ? '|data-price' : 'prices.price')
                    ->hintIcon(Icons::Help->value, 'Optional. The variant price, when variants are priced differently')
                    ->visible(fn (Get $get): bool => $isJson($get) || $isDom($get)),
                TextInput::make('variants.price_divisor')
                    ->label('Price divisor')
                    ->numeric()
                    ->placeholder('100')
                    ->hintIcon(Icons::Help->value, 'Optional. Divide variant prices by this, eg 100 when prices are in cents')
                    ->visible(fn (Get $get): bool => $isJson($get) || $isDom($get)),
                TextInput::make('variants.id')
                    ->label('ID')
                    ->placeholder(fn (Get $get): string => $isDom($get) ? '|data-sku' : 'sku')
                    ->hintIcon(Icons::Help->value, 'Optional. A unique id per variant, eg SKU, so a picked variant can be pinned exactly')
                    ->visible(fn (Get $get): bool => $isJson($get) || $isDom($get)),
            ])
                ->statePath('scrape_strategy')
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }

    /**
     * Turns the page price into the price the user pays: swap the tax the page includes
     * for the tax the user pays, and add shipping. Saving changed settings can apply them
     * to past prices too.
     *
     * @return array<int, Component>
     */
    protected static function getPriceAdjustmentsTab(): array
    {
        return [
            self::makeSection('Tax and shipping', fn (): string => Store::canChangePriceAdjustments()
                ? __('Optional. Add tax and shipping to the page price, to track the price you pay. Applies to the prices of all users.')
                : __('Optional. Add tax and shipping to the page price, to track the price you pay. Only an admin can change these settings, because they apply to the prices of all users.'), [
                    TextInput::make('settings.price_adjustments.tax_included_percent')
                        ->label('Page price includes tax (%)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->placeholder('0')
                        ->hintIcon(Icons::Help->value, 'The tax that the page price already includes, e.g. 19 for a German store')
                        ->live(onBlur: true),
                    TextInput::make('settings.price_adjustments.tax_percent')
                        ->label('Tax you pay (%)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->placeholder('0')
                        ->hintIcon(Icons::Help->value, 'The tax you pay at checkout, e.g. 23 for delivery to Portugal. Leave both tax fields at 0 if the page price already has the tax you pay')
                        ->live(onBlur: true),
                    TextInput::make('settings.price_adjustments.shipping_cost')
                        ->label('Flat shipping fee')
                        ->numeric()
                        ->minValue(0)
                        ->placeholder('0')
                        ->hintIcon(Icons::Help->value, 'The shipping cost in the store currency. Used when the shipping strategy is empty or finds no value')
                        ->live(onBlur: true),
                    TextInput::make('settings.price_adjustments.free_shipping_from')
                        ->label('Free shipping from')
                        ->numeric()
                        ->minValue(0)
                        ->placeholder('0')
                        ->hintIcon(Icons::Help->value, 'Shipping is free when the price after tax reaches this amount. Leave at 0 for no threshold')
                        ->live(onBlur: true),
                    Toggle::make('settings.price_adjustments.tax_on_shipping')
                        ->label('Apply tax to shipping')
                        ->hintIcon(Icons::Help->value, 'Apply the same tax adjustment to the shipping cost as to the page price')
                        ->live()
                        ->columnSpanFull(),
                    ...self::makePastPricesFields(
                        fn (Get $get, ?Store $record): bool => self::priceAdjustmentsChanged($get, $record),
                        dehydrated: false,
                    ),
                    Actions::make([
                        self::getRecalculatePricesAction(),
                    ])
                        ->columnSpanFull()
                        ->visible(fn (string $operation): bool => $operation === 'edit' && Store::canChangePriceAdjustments()),
                ])
                ->disabled(fn (): bool => ! Store::canChangePriceAdjustments()),

            self::makeStrategySection('shipping', 'Shipping from the page', __('Optional. Where the page shows the shipping cost. A value without a number, such as "FREE", is free shipping. When nothing is found, the flat shipping fee is used.'), self::makeStrategyInput('shipping', required: false, allowSchemaOrg: false))
                ->disabled(fn (): bool => ! Store::canChangePriceAdjustments()),
        ];
    }

    /**
     * The fields of the store page's "Recalculate prices" action.
     *
     * @return array<int, Component>
     */
    public static function pastPricesFormFields(): array
    {
        return self::makePastPricesFields(fn (): bool => true, offerNewOnly: false, label: 'Recalculate');
    }

    /**
     * Recalculate saved prices with the store's saved price adjustments. For a
     * recalculation that stopped, or after changing settings with "New prices only".
     */
    protected static function getRecalculatePricesAction(): FormAction
    {
        return FormAction::make('recalculatePrices')
            ->label('Recalculate prices')
            ->color('gray')
            ->icon('heroicon-o-calculator')
            ->modalHeading('Recalculate prices')
            ->modalDescription('Work out saved prices from this store again, from their page price, with the saved price adjustments. Save any changes first.')
            ->modalSubmitActionLabel('Recalculate')
            ->form(self::pastPricesFormFields())
            ->action(function (array $data, Store $record): void {
                if (! Store::canChangePriceAdjustments()) {
                    return;
                }

                self::startPriceRecalculation($record, self::pastPricesSince($data));
            });
    }

    /**
     * Queue a recalculation of the store's saved prices and tell the user the result.
     */
    public static function startPriceRecalculation(Store $store, ?CarbonInterface $since): void
    {
        if (! $store->queuePriceRecalculation($since)) {
            Notification::make()->title('Prices not recalculated')->body($store->priceRecalculationStatus())->warning()->send();

            return;
        }

        Notification::make()->title($store->priceRecalculationEstimate($since))->info()->send();
    }

    /**
     * Whether the form's price adjustments differ from the saved ones, so saving changes
     * how prices from this store are worked out.
     */
    public static function priceAdjustmentsChanged(Get $get, ?Store $record): bool
    {
        if (! $record?->exists) {
            return false;
        }

        return PriceAdjustmentsDto::fromArray((array) $get('settings.price_adjustments'))->toArray() !== $record->price_adjustments->toArray()
            || filled($get('scrape_strategy.shipping.value')) !== $record->hasShippingStrategy();
    }

    public static function testForm(Form $form, Store $store): Form
    {
        /** @var Collection<int, Url> $shortcutUrls */
        $shortcutUrls = $store->urls()
            ->with('product')
            ->whereHas('product')
            ->latest()
            ->latest('id') // deterministic tiebreaker when created_at values are equal
            ->get()
            ->unique('product_id')
            ->take(5);

        return $form
            ->columns(1)
            ->schema(array_values(array_filter([
                $shortcutUrls->isNotEmpty()
                    ? Actions::make(
                        $shortcutUrls->map(fn (Url $url): FormAction => FormAction::make('product_'.$url->getKey())
                            ->label($url->product->title)
                            ->action(fn (Get $get, EditStore $livewire) => $livewire->runScrape($url->url, $get('test_scraper')))
                        )->all()
                    )->label('Existing products')->key('product_shortcuts')
                    : null,

                TextInput::make('test_url')
                    ->label($shortcutUrls->isNotEmpty() ? 'Or product URL' : 'Product URL')
                    ->hintIcon(Icons::Help->value, 'The URL to scrape')
                    ->placeholder(fn (): ?string => filled($host = data_get($store, 'domains.0.domain'))
                        ? 'https://'.$host.'/example-product'
                        : null)
                    ->default(fn (): string => (string) data_get($store, 'settings.test_url', ''))
                    ->required()
                    ->rules([new StoreUrl])
                    ->suffixAction(
                        FormAction::make('scrape')
                            ->label('Test url scrape')
                            ->icon(Icons::Search->value)
                            ->action(function (Get $get, EditStore $livewire): void {
                                $url = (string) $get('test_url');

                                if (filled($url)) {
                                    $livewire->runScrape($url, $get('test_scraper'));
                                }
                            })
                    ),

                Section::make('Results')
                    ->description('What we could find')
                    ->extraAttributes(['class' => 'mt-4'])
                    ->visible(fn (EditStore $livewire): bool => filled($livewire->testScrapeResult))
                    ->headerActions([
                        FormAction::make('compareWithAi')
                            ->label('Compare with AI')
                            ->icon('heroicon-m-sparkles')
                            ->visible(fn (): bool => IntegrationHelper::isAiEnabled())
                            ->action(fn (EditStore $livewire) => $livewire->compareWithAi()),
                        FormAction::make('healWithAi')
                            ->label('Heal with AI')
                            ->icon('heroicon-m-wrench-screwdriver')
                            ->visible(fn (): bool => IntegrationHelper::isFeatureEnabled(AiFeature::Healing))
                            ->action(fn (EditStore $livewire) => $livewire->previewSelfHeal()),
                    ])
                    ->schema([
                        View::make('filament.resources.store-resource.test-results')
                            ->viewData(fn (EditStore $livewire): array => [
                                'scrape' => $livewire->testScrapeResult,
                                'ai' => $livewire->testAiResult,
                                'record' => $livewire->buildUnsavedStore(),
                            ]),

                        Select::make('test_scraper')
                            ->label('Change scraper')
                            ->options(ScraperService::class)
                            ->selectablePlaceholder(false)
                            ->afterStateHydrated(fn (Select $component, EditStore $livewire) => $component->state(
                                $component->getState()
                                    ?: $livewire->testScraper
                                    ?: $livewire->buildUnsavedStore()->scraper_service
                                    ?: ScraperService::Http->value
                            ))
                            ->live()
                            ->afterStateUpdated(function (EditStore $livewire, ?string $state): void {
                                if (filled($livewire->testUrl) && filled($state)) {
                                    $livewire->runScrape($livewire->testUrl, $state);
                                }
                            }),
                    ]),

                Section::make('AI healing proposal')
                    ->description('Proposed selectors — review, then apply to the form')
                    ->extraAttributes(['class' => 'mt-4'])
                    ->visible(fn (EditStore $livewire): bool => filled($livewire->healPreview))
                    ->headerActions([
                        FormAction::make('applySelfHeal')
                            ->label('Apply to form')
                            ->icon('heroicon-m-check')
                            ->action(fn (EditStore $livewire) => $livewire->applySelfHeal()),
                        FormAction::make('discardSelfHeal')
                            ->label('Discard')
                            ->color('gray')
                            ->action(fn (EditStore $livewire) => $livewire->discardSelfHeal()),
                    ])
                    ->schema([
                        View::make('filament.resources.store-resource.heal-preview')
                            ->viewData(fn (EditStore $livewire): array => ['preview' => $livewire->healPreview]),
                    ]),
            ])));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (Store $record): HtmlString => $record->domains_html)
                    ->wrap(),
                TextColumn::make('products_count')
                    ->label(__('Products'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('currency')
                    ->label(__('Currency'))
                    ->badge()
                    ->color('gray')
                    ->visibleFrom('md'),
                TextColumn::make('settings.scraper_service')
                    ->label(__('Scraper'))
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(fn (string $state) => strtoupper($state))
                    ->color(fn (Store $record): array => ScraperService::tryFrom($record->scraper_service)->getColor())
                    ->visibleFrom('md'),
            ])
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('settings->scraper_service')
                    ->options(ScraperService::class)
                    ->label('Scraper'),
            ])
            ->actions([
                RowActionMenu::make([
                    Action::make('visit')
                        ->label(__('Visit store'))
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (Store $record): ?string => self::websiteUrl($record))
                        ->openUrlInNewTab()
                        ->hidden(fn (Store $record): bool => self::websiteUrl($record) === null),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    self::makeSetLocaleBulkAction(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                $query->withCount('products');
            });
    }

    /**
     * The home page of the store's first domain, or null when it has none.
     */
    public static function websiteUrl(Store $store): ?string
    {
        $domain = collect($store->domains)
            ->map(fn (mixed $domain): mixed => is_array($domain) ? ($domain['domain'] ?? null) : $domain)
            ->first(fn (mixed $domain): bool => is_string($domain) && $domain !== '');

        return $domain ? 'https://'.$domain : null;
    }

    /**
     * A store saves its own locale and currency when it is created, so a later change
     * to the app default does not reach existing stores. This applies a locale and
     * currency to many stores at once. Saved prices are not converted. They are shown in the new currency.
     */
    protected static function makeSetLocaleBulkAction(): BulkAction
    {
        return BulkAction::make('setLocale')
            ->label('Set locale and currency')
            ->icon('heroicon-o-currency-dollar')
            ->modalDescription('The locale controls how prices are read from the page. The currency is used to display prices, including prices that are already saved. Saved prices keep their numbers and are not converted.')
            ->form(AppSettingsPage::getLocaleFormFields('locale_settings'))
            ->action(function (Collection $records, array $data): void {
                foreach ($records as $store) {
                    /** @var Store $store */
                    $settings = $store->settings ?? [];
                    $settings['locale_settings'] = [
                        'locale' => data_get($data, 'locale_settings.locale'),
                        'currency' => data_get($data, 'locale_settings.currency'),
                    ];
                    $store->update(['settings' => $settings]);
                }
            })
            ->successNotificationTitle('Locale and currency updated')
            ->deselectRecordsAfterCompletion();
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
            'index' => ListStores::route('/'),
            'create' => CreateStore::route('/create'),
            'edit' => EditStore::route('/{record}/edit'),
        ];
    }
}
