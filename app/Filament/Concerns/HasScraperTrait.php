<?php

namespace App\Filament\Concerns;

use App\Enums\AiFeature;
use App\Enums\Icons;
use App\Enums\ScraperService;
use App\Enums\ScraperStrategyType;
use App\Models\Store;
use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\ScraperServiceOptions;
use App\Services\Scrapers\Providers\ScraperProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

trait HasScraperTrait
{
    /**
     * The value strategies that a provider without page HTML fills.
     */
    public const array STRUCTURED_PROVIDER_STRATEGIES = ['title', 'price', 'image', 'availability'];

    protected static function makeStrategyInput(string $key, ?string $default = null, bool $required = true, bool $allowSchemaOrg = true): array
    {
        $typeField = Select::make($key.'.type')
            ->label(__('Type'))
            ->options(ScraperStrategyType::class)
            ->default(ScraperStrategyType::Selector->value)
            ->hintIcon(Icons::Help->value, __('How to find the value on the page'))
            ->live();

        $valueField = TextInput::make($key.'.value')
            ->label(__('Value'))
            ->default($default)
            ->hintIcon(Icons::Help->value, fn (Get $get) => ScraperStrategyType::getValueHelp($get($key.'.type')))
            ->live();

        if ($required) {
            $typeField = $typeField->required();
            $valueField = $valueField->required();
        }

        if (! $allowSchemaOrg) {
            $types = collect(ScraperStrategyType::cases())
                ->reject(fn (ScraperStrategyType $type): bool => $type === ScraperStrategyType::SchemaOrg);

            $typeField = $typeField
                ->options($types->mapWithKeys(fn (ScraperStrategyType $type): array => [$type->value => $type->getLabel()])->all())
                ->in($types->map(fn (ScraperStrategyType $type): string => $type->value)->all());
        }

        $valueField = $valueField->hidden(fn (Get $get) => ! ScraperStrategyType::needsValue($get($key.'.type')));

        return [
            $typeField,
            $valueField,
            TextInput::make($key.'.prepend')
                ->label(__('Prepend'))
                ->hidden(fn (Get $get) => ! ScraperStrategyType::needsValue($get($key.'.type')))
                ->hintIcon(Icons::Help->value, __('Optional. Text to add before the value, for example https://example.com before a relative URL')),
            TextInput::make($key.'.append')
                ->label(__('Append'))
                ->hidden(fn (Get $get) => ! ScraperStrategyType::needsValue($get($key.'.type')))
                ->hintIcon(Icons::Help->value, __('Optional. Text to add after the value')),
        ];
    }

    /**
     * @param  bool  $withProviders  Offer the scraper providers. Only stores use them.
     */
    protected static function getScraperSettings(bool $withProviders = false): Section
    {
        return Section::make(__('Scraper service'))
            ->schema(self::getScraperSettingsFields($withProviders))
            ->description(__('How pages are downloaded'))
            ->columns(2);
    }

    /**
     * The hint for the scraper service options: the browser docs for `api`, the
     * option names a provider reads for a provider.
     */
    protected static function scraperServiceSettingsHint(mixed $service): HtmlString
    {
        $provider = is_string($service) ? resolve(ScraperProviderRegistry::class)->get($service) : null;

        if (! $provider instanceof ScraperProvider) {
            return new HtmlString(e(__('One option per line.')).' <a href="https://github.com/jez500/seleniumbase-scrapper#api-endpoints" target="_blank" class="underline">'.e(__('Read the docs')).'</a>');
        }

        $keys = $provider->storeOptionKeys();

        return new HtmlString(e($keys === []
            ? __('One option per line.')
            : __('One option per line. Options: :options', ['options' => implode(', ', $keys)])));
    }

    /**
     * Whether the provider for a service key accepts any store options.
     */
    protected static function providerHasStoreOptions(mixed $service): bool
    {
        $provider = is_string($service) ? resolve(ScraperProviderRegistry::class)->get($service) : null;

        return $provider instanceof ScraperProvider && $provider->storeOptionKeys() !== [];
    }

    /**
     * When the user picks a provider that returns no page HTML, such as a product
     * API, set the title, price, image and availability strategies to Schema.org,
     * the way a preset fills the form. The user can still change them.
     */
    protected static function useSchemaOrgForStructuredProvider(Set $set, mixed $service): void
    {
        $provider = is_string($service) ? resolve(ScraperProviderRegistry::class)->get($service) : null;

        if (! $provider instanceof ScraperProvider || $provider->returnsHtml()) {
            return;
        }

        foreach (self::STRUCTURED_PROVIDER_STRATEGIES as $field) {
            $set('scrape_strategy.'.$field.'.type', ScraperStrategyType::SchemaOrg->value);
        }
    }

    /**
     * @param  bool  $withProviders  Offer the scraper providers. Only stores use them;
     *                               product sources keep `http` and `api`.
     * @return array<int, Component>
     */
    protected static function getScraperSettingsFields(bool $withProviders = false): array
    {
        $isProvider = fn (Get $get): bool => $withProviders && ScraperServiceOptions::isProvider($get('settings.scraper_service'));

        return [
            Radio::make('settings.scraper_service')
                ->label(__('Scraper service'))
                ->options(fn (?Model $record): array => $withProviders
                    ? ScraperServiceOptions::options(data_get($record, 'settings.scraper_service'))
                    : ScraperServiceOptions::builtInOptions())
                ->descriptions(fn (): array => $withProviders
                    ? ScraperServiceOptions::descriptions()
                    : array_intersect_key(ScraperServiceOptions::descriptions(), ScraperServiceOptions::builtInOptions()))
                // The stored option stays enabled. Filament rejects a disabled option, so a
                // non-admin could not save a store that already uses a paid provider.
                ->disableOptionWhen(fn (string $value, ?Model $record): bool => $withProviders
                    && $value !== data_get($record, 'settings.scraper_service')
                    && in_array($value, ScraperServiceOptions::disabledFor(auth()->user()), true))
                ->reactive()
                ->afterStateUpdated(function (Set $set, mixed $state) use ($withProviders): void {
                    if ($withProviders) {
                        self::useSchemaOrgForStructuredProvider($set, $state);
                    }
                })
                ->default(ScraperService::Http),

            Textarea::make('settings.scraper_service_settings')
                ->label(fn (Get $get): string => $isProvider($get) ? __('Provider options') : __('Browser options'))
                ->hint(fn (Get $get): HtmlString => self::scraperServiceSettingsHint($isProvider($get) ? $get('settings.scraper_service') : null))
                // A provider reads only its storeOptionKeys(), so the box shows only when it has some.
                ->hidden(fn (Get $get): bool => $isProvider($get)
                    ? ! self::providerHasStoreOptions($get('settings.scraper_service'))
                    : $get->enum('settings.scraper_service', ScraperService::class, true) !== ScraperService::Api)
                // A provider store keeps its saved options while the box is hidden, as before.
                ->dehydratedWhenHidden(fn (Get $get): bool => $isProvider($get))
                // Only an admin changes the options of a billed provider (see Store::booted()).
                ->disabled(fn (Get $get, ?Model $record): bool => $withProviders
                    && ! Store::canChangeBilledScraperService()
                    && (ScraperServiceOptions::isBilled(is_string($get('settings.scraper_service')) ? $get('settings.scraper_service') : null)
                        || ScraperServiceOptions::isBilled(data_get($record, 'settings.scraper_service'))))
                ->rows(4)
                ->placeholder(fn (Get $get): ?string => $get->enum('settings.scraper_service', ScraperService::class, true) === ScraperService::Api ? "device=Desktop Firefox\nsleep=1000" : null),

            Toggle::make('settings.ai_extraction_enabled')
                ->label(__('Use AI to find a missing price'))
                ->helperText(__('When the scrape finds no price, ask AI to read it from the page.'))
                ->live()
                ->hidden(fn (): bool => ! IntegrationHelper::isFeatureEnabled(AiFeature::Extraction))
                ->columnSpanFull(),

            Select::make('settings.ai_provider_id')
                ->label(__('AI provider'))
                ->options(fn (): array => collect(IntegrationHelper::getAiProviders())
                    ->mapWithKeys(fn ($provider): array => [$provider->id => $provider->name])
                    ->all())
                ->default(fn (): ?string => IntegrationHelper::getActiveAiProvider()?->id)
                ->required(fn (Get $get): bool => (bool) $get('settings.ai_extraction_enabled'))
                ->visible(fn (Get $get): bool => (bool) $get('settings.ai_extraction_enabled'))
                ->columnSpanFull(),

            Toggle::make('settings.ai_self_healing_disabled')
                ->label(__('Turn off AI self-healing for this store'))
                ->helperText(__('Stop AI from changing these settings when a scrape fails.'))
                ->hidden(fn (): bool => ! IntegrationHelper::isFeatureEnabled(AiFeature::Healing))
                ->columnSpanFull(),
        ];
    }
}
