<?php

namespace App\Providers\Filament;

use App\Filament\Pages\HomeDashboard;
use App\Filament\Pages\Login;
use App\Filament\Pages\StatusPage;
use App\Filament\Plugins\ApiKeyPlugin;
use App\Filament\Resources\ApiKeyResource;
use App\Filament\Resources\NotificationHistoryResource;
use App\Services\Oidc\OidcRoleSync;
use App\Services\Oidc\OidcUserResolver;
use ChrisReedIO\Socialment\Models\ConnectedAccount;
use ChrisReedIO\Socialment\SocialmentPlugin;
use Filament\Contracts\Plugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use pxlrbt\FilamentSpotlight\SpotlightPlugin;

class AdminPanelProvider extends PanelProvider
{
    public const array PRIMARY_COLOR = Color::Teal;

    public const array DEFAULT_PAGINATION = [25, 50, 100, 'all'];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->font('Inter', url: 'https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap')
            ->brandLogo(fn () => view('filament.logo'))
            ->favicon('/favicon.ico')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            // Warn before leaving a form with unsaved changes.
            ->unsavedChangesAlerts()
            ->maxContentWidth(Width::Full)
            // Scale the sidebar with the screen, so it does not take a quarter of a laptop screen.
            ->sidebarWidth('clamp(14rem, 16vw, 17rem)')
            // Teal is brand, actions and a good price. Success uses the brand colour, so the
            // panel has no second green. Rose is a bad price, violet is a user alert,
            // amber is system health.
            ->colors([
                'primary' => self::PRIMARY_COLOR,
                'gray' => Color::Zinc,
                'success' => self::PRIMARY_COLOR,
                'danger' => Color::Rose,
                'warning' => Color::Amber,
                'info' => Color::Violet,
            ])
            ->navigationItems([
                NavigationItem::make(__('Help'))
                    ->group(__('System'))
                    ->sort(1000)
                    ->url(config('price_buddy.help_url'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-question-mark-circle'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                HomeDashboard::class,
                StatusPage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                // These get auto discovered, if not add manually.
            ])
            ->plugins([
                ApiKeyPlugin::make(),
                SpotlightPlugin::make(),
                ...$this->oidcPlugins(),
            ])
            ->userMenuItems([
                MenuItem::make()
                    ->label(__('Notifications'))
                    ->icon('heroicon-o-bell')
                    ->url(fn (): string => NotificationHistoryResource::getUrl('index')),
                MenuItem::make()
                    ->label(__('API keys'))
                    ->icon('heroicon-o-key')
                    ->url(fn (): string => ApiKeyResource::getUrl('index')),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Cmd/Ctrl + K focuses the topbar search, and the field shows the key.
            ->globalSearchKeyBindings(['mod+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->breadcrumbs(false)
            ->databaseNotifications();
    }

    /**
     * Single sign-on via OIDC, only registered when OIDC_ENABLED=true.
     *
     * @see config/oidc.php
     *
     * @return list<Plugin>
     */
    protected function oidcPlugins(): array
    {
        if (! config('oidc.enabled')) {
            return [];
        }

        return [
            SocialmentPlugin::make()
                ->registerProvider('oidc', 'heroicon-o-key', config()->string('oidc.label'))
                ->createUserUsing(fn (ConnectedAccount $account) => resolve(OidcUserResolver::class)($account))
                ->preLogin(fn (ConnectedAccount $account) => resolve(OidcRoleSync::class)($account)),
        ];
    }
}
