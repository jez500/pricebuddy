@php
    use App\Filament\Widgets\NoProductsFound;
    use App\Filament\Widgets\ProductStats;
    use App\Services\Dashboard\DashboardLayoutService;

    $visible = collect($sections)->filter(fn (array $section): bool => $section['visible'])->pluck('key')->all();
    $showBuyNow = in_array('buy_now', $visible, true);
    $showAttention = in_array('needs_attention', $visible, true);
    $showAlerts = in_array('alerts', $visible, true);
    $viewIcons = ['cards' => 'heroicon-m-squares-2x2', 'list' => 'heroicon-m-list-bullet', 'gallery' => 'heroicon-m-photo'];
@endphp
<x-filament-widgets::widget>
    <div class="pb-dash">
        @if (in_array('stat_bar', $visible, true))
            @include('filament.widgets.dashboard.stat-bar', ['stats' => $sectionData['stat_bar']])
        @endif

        @php
            $hasPanelContent = $hasProducts || $sectionData['stat_bar']['tracked'] > 0
                || $sectionData['needs_attention_count'] > 0 || $sectionData['alerts_count'] > 0;
        @endphp
        @if ($hasPanelContent && ($showBuyNow || $showAttention || $showAlerts))
            <div @class(['pb-dash-top', 'pb-dash-top--single' => ! $showBuyNow || ! ($showAttention || $showAlerts)])>
                @if ($showBuyNow)
                    @include('filament.widgets.dashboard.buy-now-panel', ['products' => $sectionData['buy_now'], 'summary' => $sectionData['buy_now_summary']])
                @endif
                @if ($showAttention || $showAlerts)
                    <div class="pb-dash-top__side">
                        @if ($showAttention)
                            @include('filament.widgets.dashboard.attention-panel', ['rows' => $sectionData['needs_attention'], 'count' => $sectionData['needs_attention_count'], 'expanded' => $expandedPanels['needs_attention']])
                        @endif
                        @if ($showAlerts)
                            @include('filament.widgets.dashboard.alerts-panel', ['rows' => $sectionData['alerts'], 'count' => $sectionData['alerts_count'], 'expanded' => $expandedPanels['alerts']])
                        @endif
                    </div>
                @endif
            </div>
        @endif

        @if (in_array('recently_dropped', $visible, true))
            @include('filament.widgets.dashboard.product-section', ['sectionKey' => 'recently_dropped', 'heading' => __('Recently dropped'), 'icon' => 'heroicon-s-arrow-trending-down', 'products' => $sectionData['recently_dropped']])
        @endif

        @if (! $hasProducts)
            @livewire(NoProductsFound::class)
        @else
            <section class="pb-dash-watch" aria-labelledby="pb-watchlist">
                <div class="pb-dash-watch__head">
                    <h2 id="pb-watchlist" class="pb-dash-watch__title">{{ __('Watchlist') }}</h2>

                    <div class="pb-dash-watch__actions">
                        {{-- The filter. A filter with no products is hidden, unless it is the active one. "All" always shows. --}}
                        <x-filament::dropdown placement="bottom-end" class="pb-dash-filter" wire:key="pb-dash-filter">
                            <x-slot name="trigger">
                                <button
                                    type="button"
                                    class="pb-btn-neutral pb-dash-filter__trigger"
                                    aria-haspopup="menu"
                                    aria-expanded="false"
                                    aria-label="{{ __('Filter the watchlist: :filter', ['filter' => __(ProductStats::WATCHLIST_SEGMENTS[$segment])]) }}"
                                    x-init="const button = $el; const panel = $el.closest('.fi-dropdown')?.querySelector('.fi-dropdown-panel'); if (panel) { new MutationObserver(() => button.setAttribute('aria-expanded', panel.style.display !== 'none' ? 'true' : 'false')).observe(panel, { attributes: true, attributeFilter: ['style'] }) }"
                                >
                                    <x-filament::icon icon="heroicon-m-funnel" class="h-4 w-4" />{{ __(ProductStats::WATCHLIST_SEGMENTS[$segment]) }}<x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4" />
                                </button>
                            </x-slot>

                            <div class="pb-dash-filter__list" role="menu" aria-label="{{ __('Filter the watchlist') }}">
                                @foreach (ProductStats::WATCHLIST_SEGMENTS as $key => $label)
                                    @if ($key === 'all' || $segment === $key || $segmentCounts[$key] > 0)
                                        <button
                                            type="button"
                                            role="menuitemradio"
                                            aria-checked="{{ $segment === $key ? 'true' : 'false' }}"
                                            wire:click="setSegment('{{ $key }}')"
                                            x-on:click="close()"
                                            @class(['pb-dash-filter__item', 'is-active' => $segment === $key])
                                        >
                                            <span class="pb-dash-filter__check" aria-hidden="true">
                                                @if ($segment === $key)
                                                    <x-filament::icon icon="heroicon-m-check" class="h-4 w-4" />
                                                @endif
                                            </span>
                                            <span class="pb-dash-filter__label">{{ __($label) }}</span>
                                            <b>{{ $segmentCounts[$key] }}</b>
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </x-filament::dropdown>

                        {{-- One menu holds every view setting, so the header stays one quiet button.
                             The wire:key keeps the menu open while Livewire updates its options. --}}
                        <x-filament::dropdown placement="bottom-end" width="xs" class="pb-dash-view" wire:key="pb-dash-view">
                            <x-slot name="trigger">
                                {{-- The panel shows and hides through its style attribute, so the trigger watches it for aria-expanded.
                                     wire:ignore stops a Livewire update from setting aria-expanded back to false while the menu is open. --}}
                                <button
                                    type="button"
                                    class="pb-btn-neutral pb-dash-view__trigger"
                                    wire:ignore
                                    aria-haspopup="dialog"
                                    aria-expanded="false"
                                    x-init="const button = $el; const panel = $el.closest('.fi-dropdown')?.querySelector('.fi-dropdown-panel'); if (panel) { new MutationObserver(() => button.setAttribute('aria-expanded', panel.style.display !== 'none' ? 'true' : 'false')).observe(panel, { attributes: true, attributeFilter: ['style'] }) }"
                                >
                                    <x-filament::icon icon="heroicon-m-adjustments-horizontal" class="h-4 w-4" />{{ __('View') }}<x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4" />
                                </button>
                            </x-slot>

                            <div class="pb-dash-view__panel">
                                <fieldset class="pb-dash-view__row">
                                    <legend class="pb-dash-view__label">{{ __('Group by') }}</legend>
                                    <div class="pb-dash-view__options">
                                        @foreach (ProductStats::GROUP_OPTIONS as $value => $label)
                                            <label class="pb-dash-view__option">
                                                <input type="radio" name="pb-group-by" wire:model.live="groupBy" value="{{ $value }}" class="sr-only" />
                                                <span>{{ __($label) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>

                                <div class="pb-dash-view__row">
                                    <label for="pb-sort-by" class="pb-dash-view__label">{{ __('Sort') }}</label>
                                    <select id="pb-sort-by" class="pb-dash-select" wire:model.live="sortBy">
                                        @foreach (ProductStats::SORT_OPTIONS as $value => $label)
                                            <option value="{{ $value }}">{{ __($label) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <fieldset class="pb-dash-view__row">
                                    <legend class="pb-dash-view__label">{{ __('Show as') }}</legend>
                                    <div class="pb-dash-view__options">
                                        @foreach (ProductStats::VIEW_OPTIONS as $value => $label)
                                            <label class="pb-dash-view__option">
                                                <input type="radio" name="pb-view-mode" wire:model.live="viewMode" value="{{ $value }}" class="sr-only" />
                                                <span>
                                                    <x-filament::icon :icon="$viewIcons[$value]" class="h-4 w-4" />{{ __($label) }}
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>

                                {{-- One group has its own toggle, so these show for two groups or more. --}}
                                @if (count($groups) > 1)
                                    <div class="pb-dash-view__fold">
                                        <button type="button" wire:click="expandAllCategories" class="pb-btn-neutral">
                                            <x-filament::icon icon="heroicon-m-chevron-double-down" class="h-4 w-4" />{{ __('Expand all') }}
                                        </button>
                                        <button type="button" wire:click="collapseAllCategories" class="pb-btn-neutral">
                                            <x-filament::icon icon="heroicon-m-chevron-double-up" class="h-4 w-4" />{{ __('Collapse all') }}
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </x-filament::dropdown>
                    </div>
                </div>

                @if ($groups === [])
                    <p class="pb-dash-watch__empty">{{ __('No product matches this filter.') }}</p>
                @endif

                <div @if ($canReorder) x-sortable x-on:end.stop="$wire.reorderCategories($event.target.sortable.toArray())" @endif>
                    @foreach ($groups as $group)
                        <div
                            class="pb-dash-group"
                            wire:key="cat-{{ $group['signature'] }}"
                            data-category-signature="{{ $group['signature'] }}"
                            @if ($canReorder) x-sortable-item="{{ $group['signature'] }}" @endif
                        >
                            <h3 class="pb-dash-group__head">
                                <button
                                    type="button"
                                    wire:click="toggleCategoryCollapse('{{ $group['signature'] }}')"
                                    class="pb-dash-group__toggle"
                                    aria-expanded="{{ $group['collapsed'] ? 'false' : 'true' }}"
                                    aria-controls="cat-grid-{{ $group['signature'] }}"
                                    aria-label="{{ ($group['collapsed'] ? __('Expand') : __('Collapse')).' '.$group['heading'] }}"
                                >
                                    <x-filament::icon :icon="$group['collapsed'] ? 'heroicon-m-chevron-right' : 'heroicon-m-chevron-down'" class="h-4 w-4" />
                                </button>
                                <span @if ($canReorder) x-sortable-handle @endif @class(['pb-dash-group__name', 'cursor-ns-resize' => $canReorder])>{{ $group['heading'] }}</span>
                                <span class="pb-dash-group__count">{{ count($group['products']) }}</span>
                                @if ($group['lowestPrice'])
                                    <span class="pb-dash-group__from">{{ __('from :price', ['price' => $group['lowestPrice']]) }}</span>
                                @endif
                            </h3>

                            <div
                                id="cat-grid-{{ $group['signature'] }}"
                                @class([
                                    'pb-dash-grid',
                                    'pb-dash-grid--list' => $viewMode === DashboardLayoutService::VIEW_LIST,
                                    'pb-dash-grid--gallery' => $viewMode === DashboardLayoutService::VIEW_GALLERY,
                                    'hidden' => $group['collapsed'],
                                ])
                                data-category-signature="{{ $group['signature'] }}"
                                @if ($canReorder)
                                    x-sortable
                                    x-sortable-group="products"
                                    x-on:end.stop="$event.from === $event.to ? $wire.reorderProducts($event.to.sortable.toArray()) : $wire.moveProductToCategory($event.item.getAttribute('x-sortable-item'), $event.to.getAttribute('data-category-signature'), $event.to.sortable.toArray())"
                                @endif
                            >
                                {{-- A collapsed group does not render its cards. Opening it renders them. --}}
                                @unless ($group['collapsed'])
                                    @foreach ($group['products'] as $product)
                                        {{-- The key names the view, so a change of view renders the item again. --}}
                                        <div
                                            wire:key="prod-{{ $product->id }}{{ $viewMode === DashboardLayoutService::VIEW_CARDS ? '' : '-'.$viewMode }}"
                                            data-product-id="{{ $product->id }}"
                                            @if ($canReorder) x-sortable-item="{{ $product->id }}" @endif
                                        >
                                            @if ($viewMode === DashboardLayoutService::VIEW_LIST)
                                                <x-product-row :product="$product" :draggable="$canReorder" />
                                            @elseif ($viewMode === DashboardLayoutService::VIEW_GALLERY)
                                                <x-product-tile :product="$product" :draggable="$canReorder" />
                                            @else
                                                <x-product-card :product="$product" :draggable="$canReorder" placement="watchlist" />
                                            @endif
                                        </div>
                                    @endforeach
                                @endunless
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-filament-widgets::widget>
