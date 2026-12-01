@php
    /** @var App\Models\Product $record */
    use App\Dto\ProductPageDto;
    use App\Services\SearchService;

    $searchEnabled = SearchService::canSearch();
    $canManageHistory = auth()->user()?->can('update', $record) ?? false;
    // The open tab comes from ?tab=, so a reload or a shared link keeps it.
    $tabs = array_keys(array_filter(['overview' => true, 'insights' => true, 'history' => $canManageHistory, 'search' => $searchEnabled]));
    $requestedTab = (string) request()->query('tab', '');
    $activeTab = match (true) {
        $searchEnabled && (bool) request()->get('searchQuery') => 'search',
        in_array($requestedTab, $tabs, true) => $requestedTab,
        default => 'overview',
    };
    $page = ProductPageDto::fromProduct($record);
    $card = $page->card;
    $latest = $card->latestPrice;
    $historyCount = $canManageHistory ? $record->prices()->count() : 0;
    $nextCheck = $record->nextCheckShortLabel();
    $verdictPanelTone = $card->verdictColour;
    // Only a user who can see the price history gets links to the unusual prices in it.
    $unusualUrl = $canManageHistory ? $record->view_url.'?tab=history&unusual=1' : null;
    $unusualCount = trans_choice(':count unusual price left out|:count unusual prices left out', $card->outlierCount, ['count' => $card->outlierCount]);
@endphp
<x-filament-panels::page class="fi-dashboard-page product-view" xmlns:x-filament="http://www.w3.org/1999/html">

    <div
        x-data="{ tab: '{{ $activeTab }}' }"
        x-on:pb-open-tab.window="tab = $event.detail.tab; window.scrollTo({ top: 0, behavior: 'smooth' })"
        x-init="$watch('tab', (value) => { const url = new URL(window.location); url.searchParams.set('tab', value); if (value !== 'search') { url.searchParams.delete('searchQuery') } history.replaceState(history.state, '', url) })"
        class="pb-product"
    >
        {{-- Tabs --}}
        <x-filament::tabs :label="__('Product sections')" class="pb-product-tabs">
            <x-filament::tabs.item icon="heroicon-o-squares-2x2" @click="tab = 'overview'" :alpine-active="'tab === \'overview\''" id="pb-tab-overview-button" aria-controls="pb-tab-overview" x-bind:aria-selected="tab === 'overview' ? 'true' : 'false'">
                {{ __('Overview') }}
            </x-filament::tabs.item>

            <x-filament::tabs.item icon="heroicon-o-light-bulb" @click="tab = 'insights'" :alpine-active="'tab === \'insights\''" id="pb-tab-insights-button" aria-controls="pb-tab-insights" x-bind:aria-selected="tab === 'insights' ? 'true' : 'false'">
                {{ __('Insights') }}
            </x-filament::tabs.item>

            @if ($canManageHistory)
                <x-filament::tabs.item icon="heroicon-o-table-cells" @click="tab = 'history'" :alpine-active="'tab === \'history\''" :badge="$historyCount ?: null" id="pb-tab-history-button" aria-controls="pb-tab-history" x-bind:aria-selected="tab === 'history' ? 'true' : 'false'">
                    {{ __('Price history') }}
                </x-filament::tabs.item>
            @endif

            @if ($searchEnabled)
                {{-- No visible tab: the "Find more stores" button opens this panel. --}}
                <span x-show="tab === 'search'" x-cloak>
                    <x-filament::tabs.item icon="heroicon-o-magnifying-glass" @click="tab = 'search'" :alpine-active="'tab === \'search\''" id="pb-tab-search-button" aria-controls="pb-tab-search" x-bind:aria-selected="tab === 'search' ? 'true' : 'false'">
                        {{ __('Find more stores') }}
                    </x-filament::tabs.item>
                </span>
            @endif
        </x-filament::tabs>

        {{-- Tab content --}}
        <div class="mt-6">
            <div x-show="tab === 'overview'" @if ($activeTab !== 'overview') x-cloak @endif class="pb-product__overview" id="pb-tab-overview" role="tabpanel" aria-labelledby="pb-tab-overview-button">

                {{-- Verdict panel --}}
                <section class="pb-panel pb-verdict" aria-labelledby="pb-verdict-heading">
                    <div class="pb-verdict__main pb-verdict__main--{{ $verdictPanelTone }}">
                        <div class="pb-verdict__label">
                            <x-verdict-pill :card="$card" />
                            {{-- The same reason as the dashboard card, so the two never disagree. --}}
                            @if ($card->verdictReason)
                                <span class="pb-verdict__percent pb-tone-flat">{{ $card->verdictReason }}</span>
                            @endif
                        </div>
                        <h2 id="pb-verdict-heading" class="pb-verdict__headline">{{ $page->headline }}</h2>

                        @if ($latest?->hasVisiblePrice())
                            <div>
                                <div class="pb-verdict__price-line">
                                    <span class="pb-verdict__price">{{ $latest->getUnitPriceFormatted() }}<x-price-breakdown-marker :text="$latest->getPriceBreakdownText()" /></span>
                                    @if ($latest->hasPriceFactor())
                                        <span class="pb-verdict__per">{{ __('per :unit', ['unit' => $latest->getUnitOfMeasure()]) }}</span>
                                    @endif
                                </div>
                                <p class="pb-verdict__sub">
                                    @if ($latest->hasPriceFactor())
                                        <x-price-factor-price :cache="$latest" /> ·
                                    @endif
                                    @if ($card->deltaText && $card->hasRange)
                                        <strong class="pb-tone-flat">{{ $card->deltaText }}</strong>
                                    @endif
                                    @if ($card->avg && $card->hasRange)
                                        · {{ __('average :avg', ['avg' => $card->avg]) }}
                                    @endif
                                </p>
                                <x-original-price :cache="$latest" class="pb-verdict__sub" />
                                @if ($card->unusualToday)
                                    <p class="pb-verdict__warn">
                                        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-4 w-4" />{{ $card->unusualToday === 'low' ? __('Unusually low. Check the store page before you buy.') : __('Unusually high. Check the store page before you buy.') }}
                                    </p>
                                @endif
                            </div>
                        @else
                            <div class="pb-verdict__price pb-tone-flat">{{ __('Unavailable') }}</div>
                        @endif

                        <div class="pb-verdict__buy">
                            @if ($latest?->getUrl())
                                <a href="{{ $latest->getUrl() }}" target="_blank" rel="noopener noreferrer" @class(['pb-btn-neutral pb-btn-lg pb-verdict__buy-link', 'pb-btn-buy' => $card->isGoodToBuy])>
                                    {{ __('Buy at :store', ['store' => $latest->getStoreName()]) }}
                                    <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
                                </a>
                            @endif
                            <span class="pb-verdict__meta">
                                {{ $latest ? __($latest->getStockStatusLabel()) : '' }}@if ($card->checkedAgo) · {{ __('checked :ago', ['ago' => $card->checkedAgo]) }}@endif
                            </span>
                        </div>
                    </div>

                    <div class="pb-verdict__side">
                        @if ($card->hasRange)
                            <div class="product-price-summary">
                                <div class="pb-verdict__side-head">
                                    <p class="pb-verdict__side-title">{{ __('Where today\'s price sits') }}</p>
                                    @if ($card->outlierCount > 0)
                                        @if ($unusualUrl)
                                            <a href="{{ $unusualUrl }}" class="pb-verdict__unusual"><x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ $unusualCount }}</a>
                                        @else
                                            <span class="pb-verdict__unusual"><x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ $unusualCount }}</span>
                                        @endif
                                    @endif
                                </div>
                                <div
                                    class="pb-meter pb-meter--lg"
                                    role="img"
                                    aria-label="{{ __('Today :price. Low :low, average :avg, high :high.', ['price' => $latest?->getUnitPriceFormatted(), 'low' => $card->low, 'avg' => $card->avg, 'high' => $card->high]) }}"
                                >
                                    <span class="pb-meter__avg" style="left: {{ $card->avgPosition }}%"></span>
                                    @if ($page->target && $page->target['position'] !== null)
                                        <span class="pb-meter__target" style="left: {{ $page->target['position'] }}%"></span>
                                    @endif
                                    <span class="pb-meter__dot pb-meter__dot--{{ $card->verdictColour }}" style="left: {{ $card->pricePosition }}%"></span>
                                </div>
                                <div class="pb-meter__labels">
                                    <span>{{ __('Low') }} {{ $card->low }}</span>
                                    <span>{{ __('Avg') }} {{ $card->avg }}</span>
                                    <span>{{ __('High') }} {{ $card->high }}</span>
                                </div>
                            </div>
                        @elseif ($card->low)
                            {{-- With one price, or the same price every day, a meter would show nothing. --}}
                            <div class="product-price-summary">
                                <p class="pb-verdict__side-title">{{ __('Where today\'s price sits') }}</p>
                                <p class="pb-meter__flat">{{ __('Always :price so far', ['price' => $card->low]) }}</p>
                            </div>
                        @endif

                        <div class="pb-verdict__tiles">
                            @if ($page->lowestEver)
                                <div class="pb-tile">
                                    <div class="pb-tile__label">{{ __('12-month low') }}</div>
                                    <div class="pb-tile__value">
                                        {{ $page->lowestEverPrice }}
                                        @if ($page->lowestIsUnusual)
                                            <x-unusual-flag :url="$unusualUrl" />
                                        @endif
                                    </div>
                                    <div class="pb-tile__note">{{ $page->lowestEver['store'] }} · {{ \Illuminate\Support\Carbon::parse($page->lowestEver['date'])->isoFormat('D MMM YYYY') }}</div>
                                </div>
                            @endif
                            @if ($page->target)
                                {{-- Neutral until the target is reached, like the alert badge on the product card. --}}
                                <div @class(['pb-tile', 'pb-tile--alert' => $page->target['reached']])>
                                    <div class="pb-tile__label">
                                        <x-filament::icon icon="heroicon-m-bell" class="h-3.5 w-3.5" />{{ __('Your target') }}
                                    </div>
                                    <div class="pb-tile__value">{{ $page->target['price'] }}</div>
                                    <div class="pb-tile__note">{{ $page->target['note'] }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

                <div class="pb-product__grid">
                    <div class="pb-product__main">
                        @livewire(\App\Filament\Resources\ProductResource\Widgets\ProductUrlStats::class, ['record' => $record])
                    </div>

                    <aside class="pb-product__aside">
                        @livewire(\App\Filament\Resources\ProductResource\Widgets\ProductNotifications::class, ['record' => $record])

                        <x-filament::section compact class="pb-details">
                            <x-slot name="heading">
                                <div class="flex items-center gap-2">
                                    <x-filament::icon icon="heroicon-m-information-circle" class="w-4 h-4 text-gray-400 dark:text-gray-500"/>
                                    {{ __('Details') }}
                                </div>
                            </x-slot>

                            <dl class="pb-details__list">
                                @if ($record->tags->isNotEmpty())
                                    <dt>{{ __('Tags') }}</dt>
                                    <dd class="pb-details__tags">
                                        @foreach ($record->tags as $tag)
                                            <a href="/admin/products?tableFilters[tags][values][0]={{ $tag->id }}" class="pb-pill pb-pill--tag">{{ $tag->name }}</a>
                                        @endforeach
                                    </dd>
                                @endif
                                @if (filled($record->notes))
                                    <dt>{{ __('Notes') }}</dt>
                                    <dd>
                                        <x-filament::link tag="button" size="sm" x-on:click="$dispatch('open-modal', { id: 'pb-product-notes' })">
                                            {{ __('View notes') }}
                                        </x-filament::link>
                                    </dd>
                                @endif
                                @if ($latest?->hasPriceFactor())
                                    <dt>{{ __('Sold as') }}</dt>
                                    <dd>{{ $latest->getUnitOfMeasurePlural() }}</dd>
                                @endif
                                <dt>{{ __('Next check') }}</dt>
                                <dd>{{ $nextCheck ?? ($record->paused ? __('Paused') : '—') }}</dd>
                                <dt>{{ __('Tracking since') }}</dt>
                                <dd>{{ $record->created_at->isoFormat('D MMM YYYY') }}</dd>
                            </dl>
                        </x-filament::section>

                        @if (filled($record->notes))
                            <x-filament::modal id="pb-product-notes" width="2xl" :heading="__('Notes')">
                                <div class="prose prose-sm max-w-none dark:prose-invert">
                                    {!! \Illuminate\Support\Str::sanitizeHtml($record->notes) !!}
                                </div>
                            </x-filament::modal>
                        @endif
                    </aside>
                </div>
            </div>

            <div x-show="tab === 'insights'" @if ($activeTab !== 'insights') x-cloak @endif id="pb-tab-insights" role="tabpanel" aria-labelledby="pb-tab-insights-button">
                @include('filament.pages.product.insights.index', ['record' => $record])
            </div>

            @if ($canManageHistory)
                <div x-show="tab === 'history'" @if ($activeTab !== 'history') x-cloak @endif id="pb-tab-history" role="tabpanel" aria-labelledby="pb-tab-history-button">
                    @livewire(\App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable::class, ['record' => $record, 'unusualOnly' => request()->boolean('unusual'), 'lazy' => true])
                </div>
            @endif

            @if ($searchEnabled)
                <div x-show="tab === 'search'" @if ($activeTab !== 'search') x-cloak @endif id="pb-tab-search" role="tabpanel" aria-labelledby="pb-tab-search-button">
                    @livewire(\App\Filament\Resources\ProductResource\Widgets\CreateViaSearchForm::class, ['product' => $record, 'lazy' => true])
                </div>
            @endif

        </div>
    </div>

</x-filament-panels::page>
