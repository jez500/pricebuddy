<?php

namespace App\Filament\Concerns;

use App\Enums\AiFeature;
use App\Enums\Icons;
use App\Enums\ScraperService;
use App\Enums\ScraperStrategyType;
use App\Rules\ProxyUrl;
use App\Services\Helpers\IntegrationHelper;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Illuminate\Support\HtmlString;

trait HasScraperTrait
{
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

    protected static function getScraperSettings(): Section
    {
        return Section::make(__('Scraper service'))
            ->schema(self::getScraperSettingsFields())
            ->description(__('How pages are downloaded'))
            ->columns(2);
    }

    /**
     * @return array<int, Component>
     */
    protected static function getScraperSettingsFields(): array
    {
        return [
            Radio::make('settings.scraper_service')
                ->label(__('Scraper service'))
                ->options(ScraperService::class)
                ->descriptions([
                    ScraperService::Http->value => 'Fast. Reads the HTML that the store sends. Use it for the JSON strategy',
                    ScraperService::Api->value => 'Slower. Loads the page in a browser, for pages that build their content with JavaScript',
                ])
                ->reactive()
                ->default(ScraperService::Http),

            TextInput::make('settings.proxy')
                ->label(__('Proxy'))
                ->helperText(__("Optional. Send this store's page requests through a proxy server, for example a local FlareProxy, Byparr or Flaresolvarr proxy. Only used by the fast HTTP scraper above."))
                ->placeholder('http://proxy.example.com:3128')
                ->rules([new ProxyUrl])
                ->hidden(fn (Get $get) => $get('settings.scraper_service') !== ScraperService::Http->value)
                // Switching to the browser scraper keeps the saved proxy, it is
                // simply not used there.
                ->dehydratedWhenHidden()
                ->columnSpanFull(),

            Textarea::make('settings.scraper_service_settings')
                ->label(__('Browser options'))
                ->hint(new HtmlString('One option per line. <a href="https://github.com/jez500/seleniumbase-scrapper#api-endpoints" target="_blank" class="underline">Read the docs</a>'))
                ->hidden(fn (Get $get) => $get('settings.scraper_service') !== ScraperService::Api->value)
                ->rows(4)
                ->placeholder("device=Desktop Firefox\nsleep=1000"),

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
