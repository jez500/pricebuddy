<?php

namespace App\Filament\Pages;

use App\Enums\AiFeature;
use App\Enums\AiProvider;
use App\Enums\ExchangeRateProvider;
use App\Enums\Icons;
use App\Enums\IntegratedServices;
use App\Enums\NotificationMethods;
use App\Filament\Actions\Notifications\TestAppriseAction;
use App\Filament\Actions\Notifications\TestDiscordAction;
use App\Filament\Actions\Notifications\TestGotifyAction;
use App\Filament\Actions\Notifications\TestTelegramAction;
use App\Filament\Traits\FormHelperTrait;
use App\Filament\Traits\HasPhoneFormBar;
use App\Jobs\RegeneratePriceCache;
use App\Jobs\UpdateCurrencyConversionJob;
use App\Models\UrlResearch;
use App\Rules\ValidCron;
use App\Services\AiService;
use App\Services\CurrencyConverter;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\LocaleHelper;
use App\Services\Helpers\ScheduleHelper;
use App\Services\Helpers\SecretSettingsHelper;
use App\Services\Helpers\SettingsHelper;
use App\Services\OllamaService;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\SearchService;
use App\Settings\AppSettings;
use Closure;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Once;
use Illuminate\Support\Str;

class AppSettingsPage extends SettingsPage
{
    use FormHelperTrait;
    use HasPhoneFormBar;

    const NOTIFICATION_SERVICES_KEY = 'notification_services';

    const INTEGRATED_SERVICES_KEY = 'integrated_services';

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $title = 'Settings';

    protected static ?string $navigationGroup = 'System';

    protected static string $settings = AppSettings::class;

    public function getTitle(): string|Htmlable
    {
        return __(static::$title);
    }

    public static function getNavigationLabel(): string
    {
        return __(static::$title);
    }

    public static function getNavigationGroup(): ?string
    {
        return __(static::$navigationGroup);
    }

    protected static ?int $navigationSort = 100;

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /**
     * Ollama model names fetched per provider, keyed by provider id.
     *
     * @var array<string, array<int, string>>
     */
    public array $ollamaModels = [];

    public function save(): void
    {
        $conversionBefore = $this->currencyConversionState();

        parent::save();

        Cache::flush();
        Once::flush();
        SettingsHelper::$settings = null;

        // Changed conversion settings (or the default currency they convert into)
        // change every displayed price, so fetch rates and rebuild the price caches.
        if ($conversionBefore !== $this->currencyConversionState()) {
            UpdateCurrencyConversionJob::dispatch();

            Notification::make()
                ->title(__('Currency conversion updated'))
                ->body(__('Prices are being recalculated in the background.'))
                ->success()
                ->send();
        }
    }

    /**
     * The saved settings that decide how prices are converted.
     *
     * @return array<string, mixed>
     */
    protected function currencyConversionState(): array
    {
        // Read the settings as saved, not a copy cached earlier in the request.
        SettingsHelper::$settings = null;
        $converter = CurrencyConverter::new();
        $converter->flush();

        if (! $converter->isEnabled()) {
            return ['enabled' => false];
        }

        $provider = $converter->provider();
        $manualRates = $provider->isRemote() ? [] : $converter->manualRates();
        ksort($manualRates);

        return [
            'provider' => $provider->value,
            'currency' => $converter->targetCurrency(),
            'manual_rates' => $manualRates,
        ];
    }

    /**
     * Download exchange rates now with the saved settings, then rebuild the price caches.
     */
    public function fetchExchangeRates(): void
    {
        $converter = CurrencyConverter::new();

        if (! $converter->isEnabled() || ! $converter->provider()->isRemote()) {
            Notification::make()->title(__('Save your settings first.'))->warning()->send();

            return;
        }

        $results = $converter->syncRates();
        $errors = collect($results)->filter(fn (array $result): bool => $result['error'] !== null);

        if ($results === []) {
            Notification::make()->title(__('No store uses a currency other than :currency.', ['currency' => $converter->targetCurrency()]))->info()->send();

            return;
        }

        if (CurrencyConverter::ratesChanged($results)) {
            RegeneratePriceCache::dispatch();
        }

        $summary = collect($results)
            // The error text comes from the rate provider, so escape it before it is shown as HTML.
            ->map(fn (array $result, string $currency): string => e($result['error'] === null
                ? __(':currency: :count new rates', ['currency' => $currency, 'count' => $result['added']])
                : $currency.': '.$result['error']))
            ->implode('<br>');

        Notification::make()
            ->title($errors->isEmpty() ? __('Exchange rates updated') : __('Some exchange rates could not be fetched'))
            ->body(new HtmlString($summary))
            ->status($errors->isEmpty() ? 'success' : 'warning')
            ->send();
    }

    /**
     * Fetch installed Ollama models for a provider row and store them by id.
     */
    public function refreshOllamaModelsFor(string $providerId, ?string $baseUrl): void
    {
        if (blank($baseUrl)) {
            Notification::make()->title(__('Enter the Ollama base URL first.'))->warning()->send();

            return;
        }

        try {
            $this->ollamaModels[$providerId] = OllamaService::new()->listModels($baseUrl);

            Notification::make()
                ->title(trans_choice('Loaded :count Ollama model.|Loaded :count Ollama models.', count($this->ollamaModels[$providerId]), ['count' => count($this->ollamaModels[$providerId])]))
                ->success()
                ->send();
        } catch (\Throwable) {
            Notification::make()->title(__('Could not reach Ollama'))->body(__('No response from :url.', ['url' => $baseUrl]))->danger()->send();
        }
    }

    /**
     * Test the saved provider with the given id (requires the settings to be saved).
     */
    public function testProviderById(string $providerId): void
    {
        $provider = collect(IntegrationHelper::getAiProviders())
            ->first(fn ($p): bool => $p->id === $providerId);

        if ($provider === null) {
            Notification::make()->title(__('Save your settings before testing this provider.'))->warning()->send();

            return;
        }

        $result = AiService::new()->testProviderConfig($provider);

        if ($result === true) {
            Notification::make()->title(__('Connection succeeded'))->success()->send();

            return;
        }

        Notification::make()->title(__('Connection failed'))->body($result)->danger()->send();
    }

    /**
     * Record on each manual rate the default currency it was entered for (entered_for).
     * A rate that is new or edited gets the current default currency. A rate that is
     * unchanged keeps the currency it was entered for, so after the default currency
     * changes, each rate stays unused until that rate itself is entered again.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function stampManualRates(array $data): array
    {
        $key = CurrencyConverter::SETTINGS_KEY.'.manual_rates';
        $rows = data_get($data, $key);

        if (! is_array($rows)) {
            return $data;
        }

        $target = strtoupper((string) data_get($data, 'default_locale_settings.currency', CurrencyHelper::getCurrency()));
        $saved = collect((array) data_get(AppSettings::new()->toArray(), $key, []))
            ->filter(fn ($row): bool => is_array($row) && filled($row['currency'] ?? null))
            ->keyBy(fn (array $row): string => strtoupper((string) $row['currency']));

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $previous = $saved->get(strtoupper((string) ($row['currency'] ?? '')));
            $unchanged = $previous !== null
                && filled($previous['entered_for'] ?? null)
                && is_numeric($previous['rate'] ?? null)
                && is_numeric($row['rate'] ?? null)
                && round((float) $previous['rate'], 10) === round((float) $row['rate'], 10);

            $rows[$index]['entered_for'] = $unchanged ? strtoupper((string) $previous['entered_for']) : $target;
        }

        data_set($data, $key, $rows);

        return $data;
    }

    /**
     * Blank stored secrets so ciphertext is never sent to the browser.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);

        foreach (app(ScraperProviderRegistry::class)->all() as $provider) {
            foreach ($provider->secretFields() as $field) {
                $path = $this->scraperProviderPath($provider->key(), $field);

                if (filled(data_get($data, $path))) {
                    data_set($data, $path, null);
                }
            }
        }

        return $data;
    }

    protected function scraperProviderPath(string $key, string $field): string
    {
        return self::INTEGRATED_SERVICES_KEY.'.'.IntegratedServices::ScraperProviders->value.".{$key}.{$field}";
    }

    /**
     * Encrypt submitted provider secrets, keeping the stored value when blank.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareScraperProviderSecrets(array $data): array
    {
        $stored = AppSettings::new()->toArray();

        foreach (app(ScraperProviderRegistry::class)->all() as $provider) {
            foreach ($provider->secretFields() as $field) {
                $path = $this->scraperProviderPath($provider->key(), $field);
                $storedValue = data_get($stored, $path);

                $prepared = SecretSettingsHelper::prepareForSave(
                    data_get($data, $path),
                    is_string($storedValue) ? $storedValue : null
                );

                if (filled($prepared)) {
                    data_set($data, $path, $prepared);
                }
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = $this->stampManualRates($data);
        $data = $this->prepareScraperProviderSecrets($data);

        $existingProviders = collect(
            data_get(AppSettings::new()->toArray(), 'integrated_services.ai.providers', [])
        );

        $providers = data_get($data, 'integrated_services.ai.providers', []);

        foreach ($providers as $index => $provider) {
            // Ollama has no API key.
            if (($provider['type'] ?? null) === AiProvider::Ollama->value) {
                continue;
            }

            $keyPath = "integrated_services.ai.providers.{$index}.api_key";
            $submitted = data_get($data, $keyPath);

            $storedKey = $existingProviders->firstWhere('id', $provider['id'] ?? null)['api_key'] ?? null;
            $prepared = SecretSettingsHelper::prepareForSave($submitted, $storedKey);

            if (filled($prepared)) {
                data_set($data, $keyPath, $prepared);
            }
        }

        return $data;
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Tabs::make('Settings')
                ->persistTabInQueryString()
                ->contained(false)
                ->columnSpanFull()
                ->tabs([
                    Tabs\Tab::make(__('General'))
                        ->icon('heroicon-o-cog-6-tooth')
                        ->schema([
                            $this->getLocaleSection(),
                            $this->getLoggingSection(),
                        ]),

                    Tabs\Tab::make(__('Scraping'))
                        ->icon('heroicon-o-magnifying-glass')
                        ->schema([
                            $this->getScrapeSection(),
                            $this->getSearXngSettings(),
                            ...$this->getScraperProviderSettings(),
                        ]),

                    Tabs\Tab::make(__('Notifications'))
                        ->icon('heroicon-o-bell')
                        ->schema([
                            $this->getEmailSettings(),
                            $this->getPushoverSettings(),
                            $this->getGotifySettings(),
                            $this->getAppriseSettings(),
                            $this->getTelegramSettings(),
                            $this->getDiscordSettings(),
                            $this->getNtfySettings(),
                        ]),

                    Tabs\Tab::make(__('Currency'))
                        ->icon('heroicon-o-currency-dollar')
                        ->schema([
                            $this->getCurrencyConversionSection(),
                        ]),

                    Tabs\Tab::make(__('AI'))
                        ->icon('heroicon-o-sparkles')
                        ->schema([
                            $this->getAiSettings(),
                        ]),
                ]),
        ]);
    }

    protected function getScrapeSection(): Section
    {
        return self::makeSection('Scrape Settings', __('When product pages are fetched, and how failed fetches are retried.'), [
            TextInput::make('scrape_schedule')
                ->label(__('Fetch schedule'))
                ->hintIcon(Icons::Help->value, __('Cron expression to control scraping. Use https://crontab.guru to build an expression.'))
                ->rule(new ValidCron)
                ->live()
                ->helperText(fn (Get $get) => ScheduleHelper::parseCronExpression($get('scrape_schedule')))
                ->required(),
            TextInput::make('scrape_cache_ttl')
                ->label(__('Scrape cache ttl'))
                ->hintIcon(Icons::Help->value, __('After a page is scraped, how many minutes will be the page html be cached for'))
                ->numeric()
                ->minValue(1)
                ->required(),
            TextInput::make('sleep_seconds_between_scrape')
                ->label(__('Seconds to wait before fetching next page'))
                ->hintIcon(Icons::Help->value, __('It is recommended to wait a few seconds between fetching pages to prevent being blocked'))
                ->numeric()
                ->minValue(1)
                ->required(),
            TextInput::make('max_attempts_to_scrape')
                ->label(__('Max scrape attempts'))
                ->hintIcon(Icons::Help->value, __('How many times to attempt to scrape a page before giving up'))
                ->numeric()
                ->minValue(1)
                ->required(),
            TextInput::make('scrape_retry_max_attempts')
                ->label(__('Max scrape attempts (incl. retries)'))
                ->hintIcon(Icons::Help->value, __('Total scrape attempts for a failed URL, including the original. Set to 1 to disable delayed retries.'))
                ->integer()
                ->minValue(1)
                ->required(),
            TextInput::make('scrape_retry_delay_minutes')
                ->label(__('Minutes between retry attempts'))
                ->hintIcon(Icons::Help->value, __('How long to wait before retrying a failed URL scrape'))
                ->integer()
                ->minValue(1)
                ->required(),
        ]);
    }

    protected function getLocaleSection(): Section
    {
        return self::makeSection('Locale', __('The default locale and currency for reading and showing prices.'), self::getLocaleFormFields('default_locale_settings'));
    }

    protected function getCurrencyConversionSection(): Section
    {
        $target = CurrencyHelper::getCurrency();

        return self::makeSection('Currency conversion', __(
            'Show prices from stores in other currencies in :currency, so you can compare stores and alerts work across currencies. Each price uses the exchange rate from the day it was found. Stored prices do not change, so turning this off shows the original prices again.',
            ['currency' => $target]
        ), [
            Group::make([
                Toggle::make('enabled')
                    ->label(__('Convert prices to :currency', ['currency' => $target]))
                    ->live(),

                Group::make([
                    Radio::make('provider')
                        ->label(__('Exchange rates'))
                        ->options(collect(ExchangeRateProvider::cases())
                            ->mapWithKeys(fn (ExchangeRateProvider $provider): array => [$provider->value => $provider->getLabel()])
                            ->all())
                        ->descriptions(collect(ExchangeRateProvider::cases())
                            ->mapWithKeys(fn (ExchangeRateProvider $provider): array => [$provider->value => $provider->getDescription()])
                            ->all())
                        ->default(ExchangeRateProvider::Frankfurter->value)
                        ->required()
                        ->live(),

                    Repeater::make('manual_rates')
                        ->label(__('Manual rates'))
                        ->addActionLabel(__('Add rate'))
                        ->helperText(fn (): string => ($stale = CurrencyConverter::new()->staleManualRates())
                            ? __('The rates for :list were entered for another default currency, so they are not used. Enter them again in :currency.', ['list' => implode(', ', array_keys($stale)), 'currency' => $target])
                            : __('How many :currency one unit of each currency is worth.', ['currency' => $target]))
                        ->visible(fn (Get $get): bool => $get('provider') === ExchangeRateProvider::Manual->value)
                        ->schema([
                            Select::make('currency')
                                ->label(__('Currency'))
                                ->searchable()
                                ->options(LocaleHelper::getAllCurrencyLocalesAsOptions())
                                ->required()
                                ->distinct(),
                            TextInput::make('rate')
                                ->label(__('Value of 1 unit in :currency', ['currency' => $target]))
                                ->numeric()
                                ->minValue(0.000001)
                                ->required(),
                        ])
                        ->columns(2),

                    Section::make(__('Rates in use'))
                        ->compact()
                        ->schema([
                            Placeholder::make('rates_status')
                                ->hiddenLabel()
                                ->columnSpanFull()
                                ->content(fn (): HtmlString => new HtmlString(view('filament.pages.settings.exchange-rates-status', [
                                    'converter' => CurrencyConverter::new(),
                                ])->render())),

                            Actions::make([
                                Action::make('fetchExchangeRates')
                                    ->label(__('Fetch rates now'))
                                    ->icon('heroicon-m-arrow-path')
                                    ->color('gray')
                                    ->action(fn (AppSettingsPage $livewire) => $livewire->fetchExchangeRates()),
                            ])->visible(fn (Get $get): bool => $get('provider') !== ExchangeRateProvider::Manual->value),
                        ]),
                ])->hidden(fn (Get $get): bool => ! $get('enabled')),
            ])->statePath(CurrencyConverter::SETTINGS_KEY)->columnSpanFull(),
        ], columns: 1);
    }

    protected function getLoggingSection(): Section
    {
        return self::makeSection('Logging', __('How long log messages are kept.'), [
            Select::make('log_retention_days')
                ->label(__('Log retention days'))
                ->options([
                    7 => '7 days',
                    14 => '14 days',
                    30 => '30 days',
                    90 => '90 days',
                    180 => '180 days',
                    365 => '365 days',
                ])
                ->hintIcon(Icons::Help->value, __('How many days to keep logs for'))
                ->required(),
        ]);
    }

    protected function getEmailSettings(): Section
    {
        return self::makeSettingsSection(
            'Email',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Mail->value,
            [
                TextInput::make('smtp_host')
                    ->label(__('SMTP host'))
                    ->hintIcon(Icons::Help->value, __('Host domain or IP address of the SMTP server'))
                    ->required(),
                TextInput::make('smtp_port')
                    ->label(__('SMTP port'))
                    ->hintIcon(Icons::Help->value, __('The port of the SMTP server'))
                    ->required()
                    ->default('25'),
                TextInput::make('smtp_user')
                    ->label(__('SMTP username'))
                    ->hintIcon(Icons::Help->value, __('The optional username for the SMTP server')),
                TextInput::make('smtp_password')
                    ->password()
                    ->label(__('SMTP password'))
                    ->hintIcon(Icons::Help->value, __('The optional password for the SMTP server')),
                TextInput::make('from_address')
                    ->required()
                    ->label(__('From address'))
                    ->hintIcon(Icons::Help->value, __('The email address to send emails from')),
                Select::make('encryption')
                    ->label(__('Encryption'))
                    ->placeholder(__('None'))
                    ->options([
                        'tls' => 'TLS',
                        'ssl' => 'SSL',
                    ])
                    ->hintIcon(Icons::Help->value, __('The encryption method to use when sending emails')),
            ],
            __('SMTP settings for sending emails.'),
        );
    }

    protected function getPushoverSettings(): Section
    {
        return self::makeSettingsSection(
            'Pushover',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Pushover->value,
            [
                TextInput::make('token')
                    ->label(__('Pushover token'))
                    ->hint(new HtmlString('<a href="https://pushover.net/apps/build" target="_blank">Create an application</a>'))
                    ->required(),
            ],
            __('Push notifications via Pushover.'),
        );
    }

    protected function getGotifySettings(): Section
    {
        return self::makeSettingsSection(
            'Gotify',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Gotify->value,
            [
                TextInput::make('url')
                    ->label(__('Gotify server URL'))
                    ->placeholder('https://gotify.example.com')
                    ->required(),
                TextInput::make('token')
                    ->label(__('Application token'))
                    ->required()
                    ->password()
                    ->suffixAction(
                        TestGotifyAction::make()
                            ->setSettings(fn () => $this->form->getState()['notification_services']['gotify'] ?? []),
                    ),
            ],
            __('Push notifications via Gotify.'),
        );
    }

    protected function getAppriseSettings(): Section
    {
        return self::makeSettingsSection(
            'Apprise',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Apprise->value,
            [
                TextInput::make('url')
                    ->label(__('Apprise API server URL'))
                    ->placeholder('https://apprise.example.com')
                    ->required(),
                TextInput::make('token')
                    ->label(__('Configuration token'))
                    ->required()
                    ->suffixAction(
                        TestAppriseAction::make()
                            ->setSettings(fn () => data_get($this->form->getState(), 'notification_services.apprise', [])),
                    ),
            ],
            __('Push notifications via Apprise.'),
        );
    }

    protected function getTelegramSettings(): Section
    {
        return self::makeSettingsSection(
            'Telegram',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Telegram->value,
            [
                TextInput::make('bot_token')
                    ->label(__('Bot token'))
                    ->password()
                    ->required()
                    ->hint(new HtmlString('<a href="https://t.me/botfather" target="_blank">Create a bot</a>'))
                    ->hintIcon(Icons::Help->value, __('Create a bot with @BotFather and paste the token here. Each user then adds their own chat id in their profile.'))
                    ->suffixAction(
                        TestTelegramAction::make()
                            ->setSettings(fn () => data_get($this->form->getState(), 'notification_services.telegram', [])),
                    ),
            ],
            __('Push notifications via a Telegram bot.'),
        );
    }

    protected function getDiscordSettings(): Section
    {
        return self::makeSettingsSection(
            'Discord',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Discord->value,
            [
                TextInput::make('webhook_url')
                    ->label(__('Default webhook URL'))
                    ->url()
                    ->password()
                    ->revealable()
                    ->placeholder('https://discord.com/api/webhooks/...')
                    ->hintIcon(Icons::Help->value, __('Optional default Discord channel webhook. Users can override this with their own webhook in their profile.'))
                    ->suffixAction(
                        TestDiscordAction::make()
                            ->setSettings(fn () => data_get($this->form->getState(), 'notification_services.discord', [])),
                    ),
            ],
            __('Push notifications to a Discord channel via webhooks.'),
        );
    }

    protected function getNtfySettings(): Section
    {
        return self::makeSettingsSection(
            'ntfy',
            self::NOTIFICATION_SERVICES_KEY,
            NotificationMethods::Ntfy->value,
            [
                TextInput::make('server_url')
                    ->label(__('Server URL'))
                    ->url()
                    ->placeholder('https://ntfy.sh')
                    ->hintIcon(Icons::Help->value, __('Leave blank to use the public ntfy.sh server, or enter your self-hosted server URL.')),
                TextInput::make('username')
                    ->label(__('Username'))
                    ->hintIcon(Icons::Help->value, __('Optional. Only needed for protected self-hosted servers.')),
                TextInput::make('password')
                    ->label(__('Password'))
                    ->password()
                    ->hintIcon(Icons::Help->value, __('Optional. Only needed for protected self-hosted servers.')),
            ],
            __('Push notifications via ntfy. Each user subscribes to their own topic in their profile.'),
        );
    }

    /**
     * One collapsible section per registered scraper provider, none when there are no providers.
     *
     * @return array<int, Section>
     */
    protected function getScraperProviderSettings(): array
    {
        $providers = app(ScraperProviderRegistry::class)->all();

        if ($providers === []) {
            return [];
        }

        $sections = collect($providers)
            ->map(fn ($provider): Section => self::makeSettingsSection(
                $provider->label(),
                self::INTEGRATED_SERVICES_KEY.'.'.IntegratedServices::ScraperProviders->value,
                $provider->key(),
                $this->prepareProviderFields($provider->key(), $provider->settingsFields(), $provider->secretFields()),
                $provider->description(),
            )->collapsible())
            ->values()
            ->all();

        return [
            Section::make(__('Scraper providers'))
                ->description(__('Paid or self-hosted services that fetch pages for a store. Turn one on here, then pick it as the scraper service of a store.'))
                ->schema($sections),
        ];
    }

    /**
     * Mask secret inputs, show whether a value is stored, and tell the user a blank
     * value keeps the stored one. A field's own helper text is kept before that hint. A required secret is
     * required only while nothing is stored for it, because the form is filled
     * with a blank value and a blank value keeps the stored one. Inputs inside
     * layout components, such as a Section, are prepared too.
     *
     * @param  array<int, mixed>  $fields
     * @param  array<int, string>  $secretFields
     * @return array<int, mixed>
     */
    protected function prepareProviderFields(string $providerKey, array $fields, array $secretFields): array
    {
        foreach ($fields as $field) {
            if ($field instanceof TextInput && in_array($field->getName(), $secretFields, true)) {
                $this->prepareSecretField($providerKey, $field);
            } elseif ($field instanceof Component) {
                // The raw schema: getChildComponents() can need a container that the field does not have yet.
                $children = (fn (): array|Closure => $this->childComponents)->call($field);

                if (is_array($children)) {
                    $this->prepareProviderFields($providerKey, $children, $secretFields);
                }
            }
        }

        return $fields;
    }

    /**
     * The field's own required condition and helper text can be closures that read the
     * form, so they are read raw here and evaluated only when Filament evaluates the field.
     */
    protected function prepareSecretField(string $providerKey, TextInput $field): void
    {
        $fieldName = $field->getName();
        /** @var bool|Closure $ownRequired */
        $ownRequired = (fn (): bool|Closure => $this->isRequired)->call($field);
        /** @var string|Htmlable|Closure|null $ownHelperText */
        $ownHelperText = (fn (): string|Htmlable|Closure|null => $this->helperText)->call($field);

        if ($ownRequired !== false) {
            $field->required(fn (TextInput $component): bool => (bool) $component->evaluate($ownRequired) && blank(
                data_get(IntegrationHelper::getScraperProviderSettings($providerKey), $fieldName)
            ));
        }

        // The stored value is never sent to the form, so a hint says whether one exists.
        // A hint that the provider set is kept.
        if ((fn (): string|Htmlable|Closure|null => $this->hint)->call($field) === null) {
            $field
                ->hint(fn (): string => match (self::storedSecretState($providerKey, $fieldName)) {
                    'stored' => __('Key stored'),
                    'undecryptable' => __('Stored key cannot be decrypted'),
                    default => __('No key stored'),
                })
                ->hintIcon(fn (): ?string => match (self::storedSecretState($providerKey, $fieldName)) {
                    'stored' => Icons::Success->value,
                    'undecryptable' => Icons::Warning->value,
                    default => null,
                })
                ->hintColor(fn (): string => match (self::storedSecretState($providerKey, $fieldName)) {
                    'stored' => 'success',
                    'undecryptable' => 'danger',
                    default => 'gray',
                });
        }

        $field->password()->revealable()->helperText(function (TextInput $component) use ($ownHelperText, $providerKey, $fieldName): string|Htmlable|null {
            $text = $component->evaluate($ownHelperText);
            $stateHint = match (self::storedSecretState($providerKey, $fieldName)) {
                'stored' => __('Leave blank to keep the current key.'),
                'undecryptable' => __('Enter the key again.'),
                default => null,
            };

            return match (true) {
                $stateHint === null => $text,
                $text instanceof Htmlable => new HtmlString($text->toHtml().' '.e($stateHint)),
                filled($text) => $text.' '.$stateHint,
                default => $stateHint,
            };
        });
    }

    /**
     * Whether a secret setting of a provider is stored: `stored`, `undecryptable`
     * (stored, but the app key cannot decrypt it) or `missing`.
     */
    protected static function storedSecretState(string $providerKey, string $fieldName): string
    {
        $stored = data_get(IntegrationHelper::getScraperProviderSettings($providerKey), $fieldName);

        return match (true) {
            ! is_string($stored) || blank($stored) => 'missing',
            SecretSettingsHelper::decrypt($stored) === null => 'undecryptable',
            default => 'stored',
        };
    }

    protected function getSearXngSettings(): Section
    {
        return self::makeSettingsSection(
            'SearXng',
            self::INTEGRATED_SERVICES_KEY,
            IntegratedServices::SearXng->value,
            [
                TextInput::make('url')
                    ->label(__('SearXng url'))
                    ->placeholder('https://searxng.homelab.com/search')
                    ->hintIcon(Icons::Help->value, __('Url of your SearXng instance, including the search path'))
                    ->required(),
                TextInput::make('search_prefix')
                    ->label(__('Search prefix'))
                    ->placeholder(__('Buy'))
                    ->hintIcon(Icons::Help->value, __('Text to prepend to the product name when searching'))
                    ->nullable(),
                TextInput::make('max_priced_results')
                    ->label(__('Stop after this many priced results'))
                    ->hintIcon(Icons::Help->value, __('Search will stop once this many results with detected prices have been found'))
                    ->integer()
                    ->minValue(1)
                    ->required()
                    ->default(SearchService::DEFAULT_MAX_PRICED_RESULTS),
                Select::make('prune_days')
                    ->label(__('Cache duration'))
                    ->required()
                    ->hintIcon(Icons::Help->value, __('How long to keep the parsed search results in the cache'))
                    ->options([
                        1 => '1 day',
                        7 => '7 days',
                        14 => '14 days',
                        30 => '30 days',
                        90 => '90 days',
                        180 => '180 days',
                        365 => '365 days',
                    ])
                    ->default(UrlResearch::DEFAULT_PRUNE_DAYS),
                Select::make('max_pages')
                    ->label(__('How many pages of results to fetch'))
                    ->required()
                    ->hintIcon(Icons::Help->value, __('The more pages you fetch, the longer it will take to search'))
                    ->options(options: [
                        1 => '1 page',
                        2 => '2 pages',
                        3 => '3 pages',
                        4 => '4 pages',
                        5 => '5 pages',
                        10 => '10 pages',
                        20 => '20 pages',
                        50 => '50 pages',
                        100 => '100 pages',
                    ])
                    ->default(SearchService::DEFAULT_MAX_PAGES),
            ],
            new HtmlString(__('Search for more product URLs with :searxng.', [
                'searxng' => '<a href="https://searxng.org/" target="_blank">SearXNG</a>',
            ])),
        );
    }

    protected function getAiSettings(): Section
    {
        return self::makeSettingsSection(
            'AI',
            self::INTEGRATED_SERVICES_KEY,
            IntegratedServices::Ai->value,
            [
                ...self::aiFeatureProviderSelects(),
                Select::make('default_provider_id')
                    ->label(__('Default provider'))
                    ->live()
                    ->options(fn (Get $get): array => collect($get('providers') ?? [])
                        ->filter(fn ($p): bool => filled($p['id'] ?? null))
                        ->mapWithKeys(fn ($p): array => [$p['id'] => filled($p['name'] ?? null) ? $p['name'] : __('Provider')])
                        ->all()),
                Repeater::make('providers')
                    ->label(__('Providers'))
                    ->addActionLabel(__('Add provider'))
                    ->collapsible()
                    ->itemLabel(fn (array $state): string => $state['name'] ?? 'Provider')
                    ->extraItemActions([
                        Action::make('testProvider')
                            ->icon('heroicon-m-signal')
                            ->tooltip(__('Test this provider (save first)'))
                            ->action(function (array $arguments, Repeater $component, AppSettingsPage $livewire): void {
                                $state = $component->getItemState($arguments['item']);
                                $livewire->testProviderById($state['id'] ?? '');
                            }),
                    ])
                    ->schema([
                        Hidden::make('id')->default(fn (): string => (string) Str::ulid()),
                        TextInput::make('name')
                            ->required()
                            ->placeholder(__('e.g. Local Ollama')),
                        Select::make('type')
                            ->options(collect(AiProvider::cases())
                                ->mapWithKeys(fn (AiProvider $provider): array => [$provider->value => $provider->label()])
                                ->all())
                            ->required()
                            ->live(),
                        TextInput::make('base_url')
                            ->label(__('Base URL'))
                            ->url()
                            ->live(onBlur: true)
                            ->helperText(fn (Get $get): string => match ($get('type')) {
                                AiProvider::Ollama->value => __('e.g. :example', ['example' => 'http://localhost:11434']),
                                AiProvider::OpenAICompatible->value => __('The address of the /v1 API, e.g. :example', ['example' => 'http://localhost:8080/v1']),
                                default => __('Leave empty to use default.'),
                            })
                            ->required(fn (Get $get): bool => AiProvider::tryFrom((string) $get('type'))?->requiresBaseUrl() ?? false),
                        TextInput::make('api_key')
                            ->label(__('API key'))
                            ->password()
                            ->revealable()
                            ->helperText(__('Leave blank to keep the current key.'))
                            ->visible(fn (Get $get): bool => $get('type') !== AiProvider::Ollama->value),
                        // Two fields share the 'model' state key, disambiguated by ->key() and
                        // toggled by ->visible() on the provider type: a free-text input for cloud
                        // providers and a searchable dropdown (with refresh) for Ollama. Keep their
                        // visible() closures mutually exclusive so exactly one writes 'model'.
                        // Build each key from the state path so it is unique per repeater row:
                        // Filament finds an action's component by key, and a fixed key would run
                        // every row's refresh action against the first row.
                        TextInput::make('model')
                            ->key(fn (TextInput $component): string => $component->getStatePath().'_text')
                            ->label(__('Model'))
                            ->placeholder('gpt-4.1-mini')
                            // The OpenAI-compatible driver has no default model.
                            ->required(fn (Get $get): bool => $get('type') === AiProvider::OpenAICompatible->value)
                            ->visible(fn (Get $get): bool => $get('type') !== AiProvider::Ollama->value),
                        Select::make('model')
                            ->key(fn (Select $component): string => $component->getStatePath().'_select')
                            ->label(__('Model'))
                            ->native(false)
                            ->searchable()
                            ->placeholder(__('Refresh to load models'))
                            ->visible(fn (Get $get): bool => $get('type') === AiProvider::Ollama->value)
                            ->options(function (AppSettingsPage $livewire, Get $get): array {
                                $models = $livewire->ollamaModels[$get('id')] ?? [];
                                $current = $get('model');

                                if (filled($current) && ! in_array($current, $models, true)) {
                                    $models[] = $current;
                                }

                                return array_combine($models, $models) ?: [];
                            })
                            ->suffixAction(
                                Action::make('refreshOllamaModels')
                                    ->icon('heroicon-m-arrow-path')
                                    ->tooltip(__('Refresh models from Ollama'))
                                    ->action(function (AppSettingsPage $livewire, Get $get): void {
                                        $livewire->refreshOllamaModelsFor($get('id'), $get('base_url'));
                                    }),
                            ),
                        TextInput::make('timeout_seconds')
                            ->label(__('Timeout seconds'))
                            ->helperText(__('Local models can take ~1 minute to cold-load.'))
                            ->numeric()->minValue(1)->default(60),
                        TextInput::make('max_tokens')
                            ->label(__('Max tokens'))
                            ->numeric()->minValue(1)->default(2000),
                        TextInput::make('temperature')
                            ->label(__('Temperature'))
                            ->numeric()->minValue(0)->maxValue(2)->default(0.2),
                    ])
                    ->columns(2),

            ],
            __('Configure one or more AI providers and choose which is used by default.'),
            cols: 1,
        );
    }

    /**
     * One provider select per AI feature: choose a provider, leave empty for the
     * default, or disable the feature. State-pathed under integrated_services.ai.
     *
     * @return array<int, Select>
     */
    protected static function aiFeatureProviderSelects(): array
    {
        return collect(AiFeature::cases())
            ->map(fn (AiFeature $feature): Select => Select::make('feature_providers.'.$feature->value)
                ->label(__(':feature provider', ['feature' => $feature->label()]))
                ->helperText(__('Leave empty to use default model'))
                ->options(fn (Get $get): array => collect($get('providers') ?? [])
                    ->filter(fn ($p): bool => filled($p['id'] ?? null))
                    ->mapWithKeys(fn ($p): array => [$p['id'] => filled($p['name'] ?? null) ? $p['name'] : 'Provider'])
                    ->all() + [IntegrationHelper::FEATURE_DISABLED => __('Disable this feature')]))
            ->all();
    }

    public static function getLocaleFormFields(string $settingsKey): array
    {
        return [
            Select::make($settingsKey.'.locale')
                ->label(__('Locale'))
                ->searchable()
                ->options(LocaleHelper::getAllLocalesAsOptions())
                ->hintIcon(Icons::Help->value, __('Primarily used when extracting and displaying prices. Help translate this app on GitHub'))
                ->required()
                ->default(CurrencyHelper::getLocale()),
            Select::make($settingsKey.'.currency')
                ->label(__('Currency'))
                ->searchable()
                ->options(LocaleHelper::getAllCurrencyLocalesAsOptions())
                ->hintIcon(Icons::Help->value, __('Default currency for extracting and displaying prices'))
                ->required()
                ->default(CurrencyHelper::getCurrency()),
        ];
    }
}
