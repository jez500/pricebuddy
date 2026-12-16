<?php

namespace App\Filament\Widgets;

use App\Dto\PriceCacheDto;
use App\Dto\ProductCardDto;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Models\Tag;
use App\Services\Dashboard\DashboardLayoutService;
use App\Services\Dashboard\DashboardSections;
use App\Services\ProductListSegments;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

class ProductStats extends Widget
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Hunting for deals…');
    }

    protected static ?int $sort = 10;

    /**
     * The page appears first, and the cards load after it. A large dashboard
     * renders many cards, which takes seconds.
     */
    protected static bool $isLazy = true;

    protected static string $view = 'filament.widgets.product-stats-grouped';

    /**
     * The watchlist chips, in display order, with their labels.
     *
     * @var array<string, string>
     */
    public const array WATCHLIST_SEGMENTS = [
        'all' => 'All',
        'good' => 'Good to buy',
        'pricey' => 'Pricey',
        'alerts' => 'Has alert',
        'attention' => 'Needs attention',
        'paused' => 'Paused',
    ];

    /** @var array<string, string> */
    public const array GROUP_OPTIONS = ['tag' => 'Tag', 'verdict' => 'Verdict', 'none' => 'None'];

    /** @var array<string, string> */
    public const array SORT_OPTIONS = ['deal' => 'Best deal first', 'drop' => 'Biggest drop', 'name' => 'Name', 'mine' => 'My order'];

    /**
     * The ways to show the products of a group. The keys are the view modes
     * of the DashboardLayoutService.
     *
     * @var array<string, string>
     */
    public const array VIEW_OPTIONS = [
        DashboardLayoutService::VIEW_CARDS => 'Cards',
        DashboardLayoutService::VIEW_LIST => 'List',
        DashboardLayoutService::VIEW_GALLERY => 'Gallery',
    ];

    /**
     * The verdict groups, in display order. "Good to buy" uses the same rule
     * as the "Good to buy" tab, so a good price that is out of stock has its
     * own group. A low-confidence verdict goes in "No verdict yet".
     *
     * @var array<string, string>
     */
    private const array VERDICT_GROUPS = [
        'good' => 'Good to buy',
        'unavailable' => 'Good price, out of stock',
        'fair' => 'Fair price',
        'pricey' => 'Pricey',
        'none' => 'No verdict yet',
    ];

    public string $groupBy = 'tag';

    public string $sortBy = 'mine';

    public string $segment = 'all';

    /**
     * The view is a stored preference, like the collapsed groups. Group, sort
     * and filter start from their defaults on each visit.
     */
    public string $viewMode = DashboardLayoutService::VIEW_CARDS;

    public function mount(): void
    {
        $this->viewMode = (new DashboardLayoutService(auth()->user()))->viewMode();
    }

    public function updatedViewMode(): void
    {
        if (! array_key_exists($this->viewMode, self::VIEW_OPTIONS)) {
            $this->viewMode = DashboardLayoutService::VIEW_CARDS;
        }

        (new DashboardLayoutService(auth()->user()))->setViewMode($this->viewMode);
    }

    public function updatedGroupBy(): void
    {
        if (! array_key_exists($this->groupBy, self::GROUP_OPTIONS)) {
            $this->groupBy = 'tag';
        }
    }

    public function updatedSortBy(): void
    {
        if (! array_key_exists($this->sortBy, self::SORT_OPTIONS)) {
            $this->sortBy = 'mine';
        }
    }

    public function setSegment(string $segment): void
    {
        $this->segment = array_key_exists($segment, self::WATCHLIST_SEGMENTS) ? $segment : 'all';
    }

    public static function getProductsGrouped(): array
    {
        return Product::query()
            ->currentUser()
            ->favourite()
            ->published()
            ->with(['tags', 'urls'])
            ->orderBy('weight')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (Product $product): bool => $product->hasPriceCache())
            ->groupBy(fn (Product $product): string => self::categorySignature($product->tags))
            ->map(fn (Collection $products): array => [
                'heading' => self::categoryHeading($products->first()->tags),
                'signature' => self::categorySignature($products->first()->tags),
                'products' => $products,
                'weight' => $products->first()->tags->count() > 0
                    ? $products->first()->tags->max('weight')
                    : 0,
            ])
            ->sortBy('weight')
            ->toArray();
    }

    public static function categorySignature(\Illuminate\Support\Collection $tags): string
    {
        return $tags->isEmpty()
            ? 'uncategorized'
            : $tags->pluck('id')->sort()->values()->implode('-');
    }

    /**
     * Deterministic display heading for a tag-set, so the same combination of
     * tags always produces one group with a stable label regardless of the
     * order tags were attached in.
     */
    public static function categoryHeading(\Illuminate\Support\Collection $tags): string
    {
        return $tags->isEmpty()
            ? 'Uncategorized'
            : $tags->sortBy('name')->pluck('name')->implode(', ');
    }

    public function getViewData(): array
    {
        $user = auth()->user();
        $layout = new DashboardLayoutService($user);
        $sectionsService = new DashboardSections($user);

        $grouped = self::getProductsGrouped();
        $watchlist = collect($grouped)->flatMap(fn (array $group): iterable => $group['products'])->unique('id')->values();

        return [
            'groups' => $this->watchlistGroups($grouped, $layout),
            'hasProducts' => $watchlist->isNotEmpty(),
            'segmentCounts' => collect(self::WATCHLIST_SEGMENTS)
                ->map(fn (string $label, string $key): int => $watchlist->filter(fn (Product $p): bool => ProductListSegments::productMatches($key, $p))->count())
                ->all(),
            'canReorder' => $this->groupBy === 'tag' && $this->sortBy === 'mine' && $this->segment === 'all',
            'sections' => $layout->sections(),
            'expandedPanels' => collect(DashboardLayoutService::PANEL_KEYS)
                ->mapWithKeys(fn (string $key): array => [$key => $layout->isPanelExpanded($key)])
                ->all(),
            'sectionData' => [
                'stat_bar' => $sectionsService->statBar(),
                'buy_now' => $sectionsService->buyNow(),
                'buy_now_summary' => $sectionsService->buyNowSummary(),
                'recently_dropped' => $sectionsService->recentlyDropped(),
                'needs_attention' => $sectionsService->failedListings(),
                'needs_attention_count' => $sectionsService->failedListingCount(),
                'alerts' => $sectionsService->recentAlerts(),
                'alerts_count' => $sectionsService->recentAlertCount(),
            ],
        ];
    }

    /**
     * Group, filter and sort the watchlist cards by the user's choices.
     *
     * @param  array<int|string, array<string, mixed>>  $grouped
     * @return array<int, array<string, mixed>>
     */
    private function watchlistGroups(array $grouped, DashboardLayoutService $layout): array
    {
        $groups = match ($this->groupBy) {
            'verdict' => $this->groupsByVerdict($grouped, $layout),
            'none' => [[
                'heading' => __('All products'),
                'signature' => 'all',
                'collapsed' => $layout->isCategoryCollapsed('all'),
                'products' => collect($grouped)->flatMap(fn (array $group): iterable => $group['products'])->unique('id')->values()->all(),
            ]],
            default => $this->orderGroups($grouped, $layout),
        };

        return collect($groups)
            ->map(function (array $group): array {
                $group['products'] = $this->sortProducts(collect($group['products'])
                    ->filter(fn (Product $p): bool => ProductListSegments::productMatches($this->segment, $p)))
                    ->values()->all();
                $group['lowestPrice'] = self::lowestPriceFormatted(collect($group['products']));

                return $group;
            })
            ->filter(fn (array $group): bool => $group['products'] !== [])
            ->values()
            ->all();
    }

    /**
     * The lowest current unit price of the given products, for the "from"
     * price in a group heading. A listing that is unavailable or has no price
     * does not count. Null when no listing counts, or when the listings use
     * more than one currency or more than one unit, because those amounts do
     * not compare. A unit price names its unit.
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    public static function lowestPriceFormatted(\Illuminate\Support\Collection $products): ?string
    {
        $prices = $products
            ->flatMap(fn (Product $product): \Illuminate\Support\Collection => $product->getPriceCache())
            ->filter(fn (PriceCacheDto $price): bool => ! $price->isUnavailable() && $price->getUnitPrice() > 0);

        if ($prices->map(fn (PriceCacheDto $price): string => $price->getCurrency())->unique()->count() !== 1) {
            return null;
        }

        // A price per kg and a price per pack do not compare either.
        if ($prices->map(fn (PriceCacheDto $price): string => $price->hasPriceFactor() ? $price->getUnitOfMeasure() : '')->unique()->count() !== 1) {
            return null;
        }

        /** @var PriceCacheDto $lowest */
        $lowest = $prices->sortBy(fn (PriceCacheDto $price): float => $price->getUnitPrice())->first();

        return $lowest->hasPriceFactor()
            ? __(':price per :unit', ['price' => $lowest->getUnitPriceFormatted(), 'unit' => $lowest->getUnitOfMeasure()])
            : $lowest->getUnitPriceFormatted();
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $grouped
     * @return array<int, array<string, mixed>>
     */
    private function groupsByVerdict(array $grouped, DashboardLayoutService $layout): array
    {
        $products = collect($grouped)->flatMap(fn (array $group): iterable => $group['products'])->unique('id');
        $groups = [];
        foreach (self::VERDICT_GROUPS as $key => $heading) {
            $groups[] = [
                'heading' => __($heading),
                'signature' => 'verdict-'.$key,
                'collapsed' => $layout->isCategoryCollapsed('verdict-'.$key),
                'products' => $products->filter(fn (Product $p): bool => self::verdictGroup($p) === $key)->values()->all(),
            ];
        }

        return $groups;
    }

    /**
     * The key of the verdict group that a product belongs to.
     */
    private static function verdictGroup(Product $product): string
    {
        $card = ProductCardDto::for($product);

        return match (true) {
            $card->isGoodToBuy => 'good',
            in_array($card->verdictTone, ['great', 'good'], true) => 'unavailable',
            $card->verdictTone === 'fair' => 'fair',
            in_array($card->verdictTone, ['pricey', 'wait'], true) => 'pricey',
            default => 'none',
        };
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @return \Illuminate\Support\Collection<int, Product>
     */
    private function sortProducts(\Illuminate\Support\Collection $products): \Illuminate\Support\Collection
    {
        return match ($this->sortBy) {
            'deal' => $products->sortByDesc(fn (Product $p): float => (float) data_get($p->insights_cache, 'dealScore.score', 0)),
            'drop' => $products->sortByDesc(fn (Product $p): float => ProductCardDto::for($p)->saving),
            'name' => $products->sortBy(fn (Product $p): string => mb_strtolower((string) $p->title)),
            default => $products,
        };
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $groups
     * @return array<int, array<string, mixed>>
     */
    private function orderGroups(array $groups, DashboardLayoutService $layout): array
    {
        $order = $layout->categoryOrder();

        $groups = collect($groups)->map(function (array $group) use ($layout): array {
            $group['collapsed'] = $layout->isCategoryCollapsed($group['signature']);

            return $group;
        });

        if ($order === []) {
            return $groups->values()->all(); // already weight-sorted by getProductsGrouped()
        }

        $rank = array_flip($order); // signature => index

        return $groups
            ->sortBy(fn (array $group): int => $rank[$group['signature']] ?? PHP_INT_MAX)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorderProducts(array $orderedIds): void
    {
        $owned = Product::query()
            ->where('user_id', auth()->id())
            ->whereIn('id', $orderedIds)
            ->pluck('id')
            ->all();

        $ownedIds = array_fill_keys(array_map('intval', $owned), true);

        DB::transaction(function () use ($orderedIds, $ownedIds): void {
            $weight = 0;
            $weights = [];

            foreach ($orderedIds as $id) {
                $id = (int) $id;

                if (! isset($ownedIds[$id])) {
                    continue;
                }

                $weights[$id] = $weight++;
            }

            if ($weights === []) {
                return;
            }

            $cases = [];
            foreach ($weights as $id => $weight) {
                $cases[] = 'WHEN '.(int) $id.' THEN '.(int) $weight;
            }

            Product::query()
                ->where('user_id', auth()->id())
                ->whereIn('id', array_keys($weights))
                ->update(['weight' => DB::raw('CASE id '.implode(' ', $cases).' END')]);
        });
    }

    /**
     * @param  array<int, string>  $orderedSignatures
     */
    public function reorderCategories(array $orderedSignatures): void
    {
        (new DashboardLayoutService(auth()->user()))->setCategoryOrder($orderedSignatures);
    }

    /**
     * Move a product into another category by replacing its tags with the
     * destination group's tag-set, then persist the destination ordering.
     * The move changes the product's tags, so a notification says so and
     * offers Undo.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function moveProductToCategory(int $productId, string $targetSignature, array $orderedIds): void
    {
        $product = Product::query()
            ->where('user_id', auth()->id())
            ->find($productId);

        if (! $product instanceof Product) {
            return;
        }

        $previousTagIds = $product->tags()->pluck('tags.id')->map(fn ($id): int => (int) $id)->all();
        $targetTagIds = $this->tagIdsForSignature($targetSignature);

        $product->tags()->sync($targetTagIds);

        $this->reorderProducts($orderedIds);

        $heading = self::categoryHeading(Tag::query()->whereIn('id', $targetTagIds)->get());

        Notification::make()
            ->title(__('Moved :title to :group', ['title' => $product->title, 'group' => __($heading)]))
            ->body(__('Its tags changed to match the group.'))
            ->success()
            ->actions([
                NotificationAction::make('undo')
                    ->label(__('Undo'))
                    ->button()
                    ->color('gray')
                    ->close()
                    ->dispatch('undo-product-move', ['productId' => $product->id, 'tagIds' => $previousTagIds, 'movedTagIds' => $targetTagIds]),
            ])
            ->send();
    }

    /**
     * Put back the tags a product had before a move. Only the user's own
     * product and the user's own tags are restored. When a later move changed
     * the tags again, this Undo is out of date, so the tags stay as they are.
     *
     * @param  array<int, int|string>  $tagIds
     * @param  array<int, int|string>|null  $movedTagIds  The tags the move set.
     */
    #[On('undo-product-move')]
    public function undoProductMove(int $productId, array $tagIds, ?array $movedTagIds = null): void
    {
        $product = Product::query()
            ->where('user_id', auth()->id())
            ->find($productId);

        if (! $product instanceof Product) {
            return;
        }

        if ($movedTagIds !== null) {
            $current = $product->tags()->pluck('tags.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $moved = collect($movedTagIds)->map(fn ($id): int => (int) $id)->sort()->values()->all();

            if ($current !== $moved) {
                Notification::make()
                    ->title(__('Not undone'))
                    ->body(__('A later move changed the tags of :title.', ['title' => $product->title]))
                    ->warning()
                    ->send();

                return;
            }
        }

        $ownedTagIds = Tag::query()
            ->where('user_id', auth()->id())
            ->whereIn('id', array_map('intval', $tagIds))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $product->tags()->sync($ownedTagIds);
    }

    /**
     * Resolve a category signature (sorted tag IDs joined by '-', or the
     * 'uncategorized' sentinel) to the current user's matching tag IDs.
     *
     * @return array<int, int>
     */
    private function tagIdsForSignature(string $signature): array
    {
        if ($signature === 'uncategorized' || $signature === '') {
            return [];
        }

        $ids = array_map('intval', explode('-', $signature));

        return Tag::query()
            ->where('user_id', auth()->id())
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Re-render when the page's Customize modal changes section visibility.
     */
    #[On('dashboard-sections-updated')]
    public function refreshSections(): void {}

    /**
     * Open or close the "Needs attention" or "Price and stock alerts" panel.
     */
    public function togglePanel(string $key): void
    {
        (new DashboardLayoutService(auth()->user()))->togglePanel($key);
    }

    public function toggleCategoryCollapse(string $signature): void
    {
        (new DashboardLayoutService(auth()->user()))->toggleCategoryCollapse($signature);
    }

    /**
     * Collapse every group that the watchlist shows now, with the current
     * grouping and filter.
     */
    public function collapseAllCategories(): void
    {
        $this->setShownCategoriesCollapsed(true);
    }

    public function expandAllCategories(): void
    {
        $this->setShownCategoriesCollapsed(false);
    }

    private function setShownCategoriesCollapsed(bool $collapsed): void
    {
        $layout = new DashboardLayoutService(auth()->user());

        $layout->setCategoriesCollapsed(
            array_map('strval', array_column($this->watchlistGroups(self::getProductsGrouped(), $layout), 'signature')),
            $collapsed,
        );
    }
}
