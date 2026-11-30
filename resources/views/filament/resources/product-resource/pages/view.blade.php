@php
    /** @var App\Models\Product $record */
    use App\Dto\ProductPageDto;
    use App\Services\SearchService;

    $searchEnabled = SearchService::canSearch();
    $canManageHistory = auth()->user()?->can('update', $record) ?? false;
    $activeTab = ($searchEnabled && request()->get('searchQuery')) ? 'search' : 'overview';
    $page = ProductPageDto::fromProduct($record);
    $card = $page->card;
    $latest = $card->latestPrice;
    $aggregates = $record->price_aggregates;
    $historyCount = $canManageHistory ? $record->prices()->count() : 0;
    $nextCheck = $record->nextCheckShortLabel();
    $verdictPanelTone = match ($card->verdictTone) {
        'great', 'good' => 'good',
        'pricey', 'wait' => 'bad',
        default => 'flat',
    };
@endphp
<x-filament-panels::page class="fi-dashboard-page product-view" xmlns:x-filament="http://www.w3.org/1999/html">

    <div x-data="{ tab: '{{ $activeTab }}' }" class="pb-product">
        {{-- Tabs --}}
        <x-filament::tabs label="Product sections" class="pb-product-tabs">
            <x-filament::tabs.item @click="tab = 'overview'" :alpine-active="'tab === \'overview\''">
                {{ __('Overview') }}
            </x-filament::tabs.item>

            <x-filament::tabs.item @click="tab = 'insights'" :alpine-active="'tab === \'insights\''">
                {{ __('Insights') }}
            </x-filament::tabs.item>

            @if ($canManageHistory)
                <x-filament::tabs.item @click="tab = 'history'" :alpine-active="'tab === \'history\''" :badge="$historyCount ?: null">
                    {{ __('Price history') }}
                </x-filament::tabs.item>
            @endif

            @if ($searchEnabled)
                {{-- No visible tab: the "Find more stores" button opens this panel. --}}
                <span x-show="tab === 'search'" x-cloak>
                    <x-filament::tabs.item @click="tab = 'search'" :alpine-active="'tab === \'search\''">
                        {{ __('Find more stores') }}
                    </x-filament::tabs.item>
                </span>
            @endif
        </x-filament::tabs>

        {{-- Tab content --}}
        <div class="mt-6">
            <div x-show="tab === 'overview'" class="pb-product__overview">

                {{-- Verdict panel --}}
                <section class="pb-panel pb-verdict" aria-labelledby="pb-verdict-heading">
                    <div class="pb-verdict__main pb-verdict__main--{{ $verdictPanelTone }}">
                        <div class="pb-verdict__label">
                            @if ($card->verdict)
                                <span class="pb-pill pb-pill--{{ $card->verdictTone }}">{{ $card->verdict }}</span>
                            @endif
                            @if ($page->percentText)
                                <span class="pb-verdict__percent pb-tone-{{ $card->priceTone }}">{{ $page->percentText }}</span>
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
                                    @if ($card->deltaText)
                                        <strong class="pb-tone-{{ $card->priceTone }}">{{ $card->deltaText }}</strong>
                                    @endif
                                    @if ($card->avg)
                                        · {{ __('average :avg', ['avg' => $card->avg]) }}
                                    @endif
                                </p>
                                <x-original-price :cache="$latest" class="pb-verdict__sub" />
                            </div>
                        @else
                            <div class="pb-verdict__price pb-tone-flat">{{ __('Unavailable') }}</div>
                        @endif

                        <div class="pb-verdict__buy">
                            @if ($latest?->getUrl())
                                <a href="{{ $latest->getUrl() }}" target="_blank" rel="noopener noreferrer" class="pb-btn-neutral pb-btn-buy pb-btn-lg">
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
                        @if ($aggregates->isNotEmpty())
                            <div class="product-price-summary">
                                <p class="pb-verdict__side-title">{{ __('Where today\'s price sits') }}</p>
                                @if ($card->meterSummary)
                                    <p class="pb-meter__summary">{{ $card->meterSummary }}</p>
                                @endif
                                <div
                                    class="pb-meter pb-meter--lg"
                                    role="img"
                                    aria-label="{{ __('Today :price. Low :low, average :avg, high :high.', ['price' => $latest?->getPriceFormatted(), 'low' => $aggregates['min'] ?? '—', 'avg' => $aggregates['avg'] ?? '—', 'high' => $aggregates['max'] ?? '—']) }}"
                                >
                                    <span class="pb-meter__avg" style="left: {{ $card->avgPosition }}%"></span>
                                    @if ($page->target)
                                        <span class="pb-meter__target" style="left: {{ $page->target['position'] }}%"></span>
                                    @endif
                                    <span class="pb-meter__dot pb-meter__dot--{{ $card->meterTone }}" style="left: {{ $card->pricePosition }}%"></span>
                                </div>
                                <div class="pb-meter__labels">
                                    <span>{{ __('Low') }} {{ $aggregates['min'] ?? '—' }}</span>
                                    <span>{{ __('Avg') }} {{ $aggregates['avg'] ?? '—' }}</span>
                                    <span>{{ __('High') }} {{ $aggregates['max'] ?? '—' }}</span>
                                </div>
                            </div>
                        @endif

                        <div class="pb-verdict__tiles">
                            @if ($page->lowestEver)
                                <div class="pb-tile">
                                    <div class="pb-tile__label">{{ __('Lowest ever') }}</div>
                                    <div class="pb-tile__value">{{ $page->lowestEverPrice }}</div>
                                    <div class="pb-tile__note">{{ $page->lowestEver['store'] }} · {{ \Illuminate\Support\Carbon::parse($page->lowestEver['date'])->isoFormat('D MMM YYYY') }}</div>
                                </div>
                            @endif
                            @if ($page->target)
                                <div class="pb-tile pb-tile--alert">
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

                        <section class="pb-panel pb-details" aria-labelledby="pb-details-heading">
                            <h2 id="pb-details-heading" class="pb-panel__title">{{ __('Details') }}</h2>
                            <dl class="pb-details__list">
                                @if ($record->tags->isNotEmpty())
                                    <dt>{{ __('Tags') }}</dt>
                                    <dd class="pb-details__tags">
                                        @foreach ($record->tags as $tag)
                                            <a href="/admin/products?tableFilters[tags][values][0]={{ $tag->id }}" class="pb-pill pb-pill--tag">{{ $tag->name }}</a>
                                        @endforeach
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
                            @if ($searchEnabled)
                                <button type="button" class="pb-btn-neutral pb-details__find" @click="tab = 'search'; window.scrollTo({ top: 0, behavior: 'smooth' })">
                                    <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4" />{{ __('Find more stores') }}
                                </button>
                            @endif
                        </section>
                    </aside>
                </div>
            </div>

            <div x-show="tab === 'insights'" x-cloak>
                @include('filament.pages.product.insights.index', ['record' => $record])
            </div>

            @if ($canManageHistory)
                <div x-show="tab === 'history'" x-cloak>
                    @livewire(\App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable::class, ['record' => $record, 'lazy' => true])
                </div>
            @endif

            @if ($searchEnabled)
                <div x-show="tab === 'search'" x-cloak>
                    @livewire(\App\Filament\Resources\ProductResource\Widgets\CreateViaSearchForm::class, ['product' => $record, 'lazy' => true])
                </div>
            @endif

        </div>
    </div>

</x-filament-panels::page>
