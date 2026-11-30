@php
    use App\Filament\Widgets\NoProductsFound;
    use App\Filament\Widgets\ProductStats;

    $visible = collect($sections)->filter(fn (array $section): bool => $section['visible'])->pluck('key')->all();
    $showBuyNow = in_array('buy_now', $visible, true);
    $showAttention = in_array('needs_attention', $visible, true);
    $showAlerts = in_array('alerts', $visible, true);
    $chipDots = ['good' => 'good', 'pricey' => 'bad', 'alerts' => 'alert', 'attention' => 'warn'];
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
            @include('filament.widgets.dashboard.product-section', ['sectionKey' => 'recently_dropped', 'heading' => 'Recently dropped', 'icon' => 'heroicon-s-arrow-trending-down', 'products' => $sectionData['recently_dropped']])
        @endif

        @if (! $hasProducts)
            @livewire(NoProductsFound::class)
        @else
            <section class="pb-dash-watch" aria-labelledby="pb-watchlist">
                <div class="pb-dash-watch__head">
                    <h2 id="pb-watchlist" class="pb-dash-watch__title">{{ __('Watchlist') }}</h2>
                    <div class="pb-dash-watch__controls">
                        <label for="pb-group-by" class="pb-dash-watch__label">{{ __('Group by') }}</label>
                        <select id="pb-group-by" class="pb-dash-select" wire:model.live="groupBy">
                            @foreach (ProductStats::GROUP_OPTIONS as $value => $label)
                                <option value="{{ $value }}">{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <select aria-label="{{ __('Sort') }}" class="pb-dash-select" wire:model.live="sortBy">
                            @foreach (ProductStats::SORT_OPTIONS as $value => $label)
                                <option value="{{ $value }}">{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="pb-dash-chips" role="group" aria-label="{{ __('Filter the watchlist') }}">
                    @foreach (ProductStats::WATCHLIST_SEGMENTS as $key => $label)
                        <button type="button" wire:click="setSegment('{{ $key }}')" aria-pressed="{{ $segment === $key ? 'true' : 'false' }}"
                            @class(['pb-dash-chip', 'is-active' => $segment === $key, 'pb-dash-chip--'.($chipDots[$key] ?? '') => isset($chipDots[$key])])>
                            {{ __($label) }} <b>{{ $segmentCounts[$key] }}</b>
                        </button>
                    @endforeach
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
                            </h3>

                            <div
                                id="cat-grid-{{ $group['signature'] }}"
                                @class(['pb-dash-grid', 'hidden' => $group['collapsed']])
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
                                        <div
                                            wire:key="prod-{{ $product->id }}"
                                            data-product-id="{{ $product->id }}"
                                            @if ($canReorder) x-sortable-item="{{ $product->id }}" @endif
                                        >
                                            <x-product-card :product="$product" :draggable="$canReorder" placement="watchlist" />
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
