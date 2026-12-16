<?php

namespace App\Filament\Pages;

use App\Dto\PriceCacheDto;
use App\Filament\Resources\ProductResource;
use App\Filament\Widgets\ProductStats;
use App\Jobs\UpdateAllPricesJob;
use App\Models\Product;
use App\Services\Dashboard\DashboardLayoutService;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentIcon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;

class HomeDashboard extends Page
{
    protected static string $routePath = '/';

    /**
     * Human labels for the toggleable dashboard sections.
     *
     * @var array<string, string>
     */
    private const SECTION_LABELS = [
        'stat_bar' => 'Summary stats',
        'buy_now' => 'Good to buy now',
        'recently_dropped' => 'Recently dropped',
        'needs_attention' => 'Needs attention',
        'alerts' => 'Price and stock alerts',
    ];

    /**
     * One line under each toggle in the Customize modal.
     */
    private const SECTION_HINTS = [
        'stat_bar' => 'Counts of your products, deals and alerts.',
        'buy_now' => 'In-stock products with a good or great price.',
        'recently_dropped' => 'Products whose price fell recently.',
        'needs_attention' => 'Listings whose last check failed.',
        'alerts' => 'Price and stock alerts sent to you this week.',
    ];

    protected static ?int $navigationSort = -2;

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ??
            static::$title ??
            __('filament-panels::pages/dashboard.title');
    }

    public static function getNavigationIcon(): string|Htmlable|null
    {
        return static::$navigationIcon
            ?? FilamentIcon::resolve('panels::pages.dashboard.navigation-item')
            ?? (Filament::hasTopNavigation() ? 'heroicon-m-home' : 'heroicon-o-home');
    }

    public static function getRoutePath(Panel $panel): string
    {
        return static::$routePath;
    }

    /**
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            ProductStats::class,
        ];
    }

    /**
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getVisibleWidgets(): array
    {
        return $this->filterVisibleWidgets($this->getWidgets());
    }

    /**
     * @return int | string | array<string, int | string | null>
     */
    public function getColumns(): int|string|array
    {
        return 1;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make($this->getColumns())
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents($this->getWidgets())),
            ]);
    }

    public function getTitle(): string|Htmlable
    {
        return static::$title ?? __('filament-panels::pages/dashboard.title');
    }

    /**
     * The number of products and the time of the newest price check.
     */
    public function getSubheading(): string|Htmlable|null
    {
        $products = $this->trackedProducts();
        $parts = [trans_choice(':count product|:count products', $products->count(), ['count' => $products->count()])];

        /** @var ?CarbonInterface $lastCheck */
        $lastCheck = $products
            ->flatMap(fn (Product $product): iterable => $product->getPriceCache())
            ->map(fn (PriceCacheDto $price): ?CarbonInterface => $price->getLastCheckDate())
            ->filter()
            ->max();

        if ($lastCheck) {
            $parts[] = __('prices checked :ago', ['ago' => $lastCheck->diffForHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW)]);
        }

        return implode(' · ', $parts);
    }

    public function getHeaderActions(): array
    {
        return [
            $this->checkAllAction()->extraAttributes(['class' => 'pb-desktop-only']),
            $this->customizeAction()->extraAttributes(['class' => 'pb-desktop-only']),
            // On a phone the header actions sit in a bar at the bottom of the screen.
            // The thumb zone goes to Add product. The occasional actions go in a menu.
            Action::make('add_product')
                ->label(__('Add product'))
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->url(ProductResource::getUrl('create'))
                ->extraAttributes(['class' => 'pb-phone-only']),
            ActionGroup::make([
                $this->checkAllAction('check_all_menu'),
                $this->customizeAction('customize_menu'),
            ])
                ->label(__('More'))
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button()
                ->dropdownPlacement('top-end')
                ->extraAttributes(['class' => 'pb-phone-only pb-phone-menu']),
        ];
    }

    /**
     * Queue a price check of every published product of the user that is not paused.
     */
    protected function checkAllAction(string $name = 'check_all'): Action
    {
        return Action::make($name)
            ->label(__('Check all now'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->action(function (): void {
                $ids = Product::query()
                    ->where('user_id', auth()->id())
                    ->published()
                    ->where('paused', false)
                    ->pluck('id');

                $ids->chunk((int) config('price_buddy.chunk_size', 10) ?: 10)
                    ->each(fn ($chunk) => UpdateAllPricesJob::dispatch($chunk->values()->all()));

                Notification::make()
                    ->title(trans_choice('Checking :count product|Checking :count products', $ids->count(), ['count' => $ids->count()]))
                    ->body(__('New prices appear when the checks finish.'))
                    ->success()
                    ->send();
            });
    }

    /**
     * @return Collection<int, Product>
     */
    protected function trackedProducts(): Collection
    {
        return Product::query()
            ->currentUser()
            ->published()
            ->favourite()
            ->get()
            ->filter(fn (Product $product): bool => $product->hasPriceCache());
    }

    protected function customizeAction(string $name = 'customize'): Action
    {
        return Action::make($name)
            ->label(__('Customize'))
            ->icon('heroicon-o-adjustments-horizontal')
            ->color('gray')
            ->modalHeading(__('Customize dashboard'))
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel(__('Save'))
            // Buy is the only filled brand-colour button.
            ->modalSubmitAction(fn (Action $action): Action => $action->color('gray'))
            ->fillForm(fn (): array => $this->currentSectionVisibility())
            ->schema(
                array_map(
                    fn (string $key): Toggle => Toggle::make($key)
                        ->label(__(self::SECTION_LABELS[$key]))
                        ->helperText(__(self::SECTION_HINTS[$key])),
                    DashboardLayoutService::SECTION_KEYS,
                )
            )
            ->action(function (array $data): void {
                $layout = new DashboardLayoutService(auth()->user());

                foreach (DashboardLayoutService::SECTION_KEYS as $key) {
                    $layout->setSectionVisible($key, (bool) ($data[$key] ?? false));
                }

                $this->dispatch('dashboard-sections-updated');
            });
    }

    /**
     * @return array<string, bool>
     */
    protected function currentSectionVisibility(): array
    {
        $layout = new DashboardLayoutService(auth()->user());

        $visibility = [];
        foreach (DashboardLayoutService::SECTION_KEYS as $key) {
            $visibility[$key] = $layout->isSectionVisible($key);
        }

        return $visibility;
    }
}
