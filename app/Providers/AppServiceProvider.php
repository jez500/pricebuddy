<?php

namespace App\Providers;

use App\Enums\NotificationMethods;
use App\Filament\Resources\ProductResource;
use App\Filament\Support\BrandButtonComponent;
use App\Models\Product;
use App\Models\ProductSource;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use App\Policies\LogMessagePolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProductSourcePolicy;
use App\Policies\StorePolicy;
use App\Policies\TagPolicy;
use App\Policies\UserPolicy;
use App\Services\CurrencyConverter;
use App\Services\Helpers\NotificationsHelper;
use App\Services\Helpers\QueueHelper;
use App\Services\Helpers\SettingsHelper;
use App\Services\Oidc\OidcClaims;
use App\Services\Scrapers\GuardedWebScraperApi;
use App\Services\Scrapers\Providers\Presets\ContextDevProvider;
use App\Services\Scrapers\Providers\Presets\CustomFetchApiProvider;
use App\Services\Scrapers\Providers\Presets\CustomProxyProvider;
use App\Services\Scrapers\Providers\Presets\FirecrawlProvider;
use App\Services\Scrapers\Providers\Presets\ScavioProvider;
use App\Services\Scrapers\Providers\Presets\ScraperApiProvider;
use App\Services\Scrapers\Providers\Presets\ScrapflyProvider;
use App\Services\Scrapers\Providers\Presets\ScrapingBeeProvider;
use App\Services\Scrapers\Providers\Presets\ZenRowsProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\ScraperFactory;
use App\Services\Scrapers\Utf8WebScraperHttp;
use ChrisReedIO\Socialment\Models\ConnectedAccount;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Navigation\MenuItem;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Facades\FilamentView;
use Filament\Support\View\Components\ButtonComponent;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use Illuminate\Support\ServiceProvider;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Jez500\WebScraperForLaravel\WebScraperHttp;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Convert scraped pages to UTF-8 before they are cached (#203).
        $this->app->bind(WebScraperHttp::class, Utf8WebScraperHttp::class);
        $this->app->bind(WebScraperApi::class, GuardedWebScraperApi::class);

        $this->app->singleton(ScraperProviderRegistry::class);
        $this->app->singleton('web_scraper', fn ($app) => new ScraperFactory($app->make(ScraperProviderRegistry::class)));

        // Scoped so loaded exchange rates are dropped between requests and queued jobs.
        $this->app->scoped(CurrencyConverter::class);
        // Claims from the current OIDC login, shared between provider and role sync.
        $this->app->scoped(OidcClaims::class);

        // Filled brand buttons keep white text on teal-700. See BrandButtonComponent.
        $this->app->bind(ButtonComponent::class, fn ($app, array $parameters): BrandButtonComponent => new BrandButtonComponent(...$parameters));
    }

    public function boot(): void
    {
        $this->registerPolicies();
        $this->registerScraperProviders();
        $this->flushMemosBetweenJobs();
        $this->doNotStoreOidcTokens();
        $this->registerFilamentSettings();
        $this->setConfigFromAppSettings();
        $this->registerAbout();
        $this->configureTopbarSearch();
        $this->authorizePackages();
    }

    /**
     * A queue worker runs many jobs in one process, and once() keeps its values for
     * the whole process. Flush them before each job, so a job reads the current
     * settings, such as a scraper provider that an admin turned off or a new key.
     */
    protected function flushMemosBetweenJobs(): void
    {
        Queue::before(function (): void {
            Once::flush();
        });
    }

    protected function registerScraperProviders(): void
    {
        $registry = $this->app->make(ScraperProviderRegistry::class);

        foreach ([
            CustomFetchApiProvider::class,
            CustomProxyProvider::class,
            ScrapingBeeProvider::class,
            ZenRowsProvider::class,
            ScraperApiProvider::class,
            ScrapflyProvider::class,
            FirecrawlProvider::class,
            ContextDevProvider::class,
            ScavioProvider::class,
        ] as $provider) {
            $registry->register($provider);
        }
    }

    protected function registerPolicies(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(ProductSource::class, ProductSourcePolicy::class);
        Gate::policy(Store::class, StorePolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(LogMessage::class, LogMessagePolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
    }

    protected function registerFilamentSettings(): void
    {
        // Filament builds a label from the field name when a field has none.
        // Translate those labels too.
        Field::configureUsing(fn (Field $field) => $field->translateLabel());
        // Filament 5 draws a hint icon with no colour in the primary colour. Hint icons are help, not actions.
        Field::configureUsing(fn (Field $field) => $field->hintColor('gray'));
        Column::configureUsing(fn (Column $column) => $column->translateLabel());
        BaseFilter::configureUsing(fn (BaseFilter $filter) => $filter->translateLabel());
        Entry::configureUsing(fn (Entry $entry) => $entry->translateLabel());

        // Keep the Filament 3 defaults that the layouts were designed for.
        // Filters apply at once, and layout components span the full width.
        Table::configureUsing(fn (Table $table) => $table->deferFilters(false));
        Grid::configureUsing(fn (Grid $grid) => $grid->columnSpanFull());
        Section::configureUsing(fn (Section $section) => $section->columnSpanFull());
        Fieldset::configureUsing(fn (Fieldset $fieldset) => $fieldset->columnSpanFull());

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => Blade::render(
                '@vite([\'resources/scss/app.scss\', \'resources/js/app.js\'])'.
                '@include(\'body.js-settings\')'.
                '<link rel="manifest" href="/manifest.json">'.
                '<script src="/js/clipboard.js"></script>'
            ),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_FOOTER,
            fn (): string => view('components.sidebar-footer', [
                'content' => config('app.version', 'development'),
            ])->render(),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_AFTER,
            fn (): string => view('components.topbar-add-product', [
                'url' => ProductResource::getUrl('create'),
            ])->render(),
        );

        Filament::registerUserMenuItems([
            MenuItem::make()
                ->label(__('Account settings'))
                ->url(fn () => '/admin/users/'.auth()->id().'/edit')
                ->icon('heroicon-s-cog'),
        ]);
    }

    protected function setConfigFromAppSettings(): void
    {
        // Email.
        $mail = NotificationMethods::Mail->value;
        if (NotificationsHelper::isEnabled($mail)) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => NotificationsHelper::getSetting($mail, 'smtp_host'),
                'mail.mailers.smtp.port' => NotificationsHelper::getSetting($mail, 'smtp_port'),
                'mail.mailers.smtp.username' => NotificationsHelper::getSetting($mail, 'smtp_user'),
                'mail.mailers.smtp.password' => NotificationsHelper::getSetting($mail, 'smtp_password'),
                'mail.mailers.smtp.encryption' => NotificationsHelper::getSetting($mail, 'encryption') ?: null,
                'mail.from.address' => NotificationsHelper::getSetting($mail, 'from_address', 'hello@example.com'),
            ]);
        }

        // Pushover.
        $pushover = NotificationMethods::Pushover->value;
        if (NotificationsHelper::isEnabled($pushover)) {
            config([
                'services.pushover.token' => NotificationsHelper::getSetting($pushover, 'token'),
            ]);
        }

        // Logging.
        config([
            'logging.channels.db.days' => SettingsHelper::getSetting('log_retention_days', 7),
        ]);
    }

    protected function registerAbout(): void
    {
        AboutCommand::add('PriceBuddy', fn () => [
            'Version' => config('app.version', 'development'),
            'Queue Worker' => QueueHelper::isRunning() ? 'Running' : 'Stopped',
        ]);
    }

    protected function authorizePackages(): void
    {
        Gate::define('viewApiDocs', function (?User $user) {
            return ! is_null($user);
        });
    }

    /**
     * Socialment saves the provider's access and refresh tokens in plain text.
     * PriceBuddy never calls the provider after login, so don't keep them.
     */
    protected function doNotStoreOidcTokens(): void
    {
        ConnectedAccount::saving(function (ConnectedAccount $account): void {
            $account->setAttribute('token', '');
            $account->setAttribute('refresh_token', null);
        });
    }

    /**
     * Cmd/Ctrl + K focuses the topbar search, so Spotlight keeps only Cmd/Ctrl + /.
     * The placeholder names what the search finds. addLines() marks the
     * translation group as loaded, so Filament's own file is loaded first.
     * Otherwise its other lines (instructions, results label, result count)
     * would be missing.
     */
    protected function configureTopbarSearch(): void
    {
        config()->set('livewire-ui-spotlight.shortcuts', ['slash']);

        $translator = app('translator');
        $translator->load('filament-panels', 'global-search', app()->getLocale());

        $translator->addLines(
            [
                'global-search.field.label' => __('Search products, stores and URLs'),
                'global-search.field.placeholder' => __('Search products, stores, URLs'),
                'global-search.no_results_message' => __('No search results found.'),
            ],
            app()->getLocale(),
            'filament-panels',
        );
    }
}
