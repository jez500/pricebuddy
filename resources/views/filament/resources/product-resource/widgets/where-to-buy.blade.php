@php
    use App\Dto\ProductPageDto;
    use App\Services\SearchService;

    /** @var \App\Models\Product $record */
    $record = $this->record;
    $page = ProductPageDto::fromProduct($record);
    // Show unit and pack prices when any listing is a pack, not only the first one.
    $packListing = collect([...$page->inStock, ...$page->outOfStock])->first(fn (array $row): bool => $row['cache']->hasPriceFactor());
    $unit = $packListing ? $packListing['cache']->getUnitOfMeasure() : null;
    // Mint and a filled Buy mean a good price, so the cheapest row gets them only
    // when the product is good to buy. Listings in different currencies are not ranked.
    $isGoodToBuy = $page->card->isGoodToBuy && ! $page->mixedCurrencies;
    $ranked = count($page->inStock) > 1 && ! $page->mixedCurrencies;
    $searchEnabled = SearchService::canSearch();
@endphp
<x-filament-widgets::widget>
    <section class="pb-panel pb-where" aria-labelledby="pb-where-heading">
        <header class="pb-panel__head">
            <div>
                <h2 id="pb-where-heading" class="pb-panel__title">{{ __('Where to buy') }}</h2>
                <p class="pb-panel__sub">
                    @if ($page->mixedCurrencies)
                        {{ __('These listings use different currencies, so they are not ranked.') }}
                    @else
                        {{ $unit ? __('Sorted by price per :unit. Pack price is what you pay.', ['unit' => $unit]) : __('Sorted by price, in-stock listings first.') }}
                    @endif
                </p>
            </div>
            <div class="pb-where__actions">
                <button type="button" class="pb-btn-neutral" wire:click="mountAction('addUrl')">
                    <x-filament::icon icon="heroicon-m-plus" class="h-4 w-4" />{{ __('Add URL') }}
                </button>
                @if ($searchEnabled)
                    {{-- The search panel is a tab of the page, outside this widget. --}}
                    <button type="button" class="pb-btn-neutral" x-on:click="$dispatch('pb-open-tab', { tab: 'search' })">
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4" />{{ __('Find more') }}
                    </button>
                @endif
            </div>
        </header>

        @if ($page->inStock === [] && $page->outOfStock === [])
            <p class="pb-panel__empty">{{ __('No listings yet. Add a URL to start tracking prices.') }}</p>
        @endif

        @if ($page->inStock !== [])
            <div class="pb-where__scroll">
                <table class="pb-where__table">
                    <thead>
                        <tr>
                            <th>{{ __('Store') }}</th>
                            <th class="pb-num">{{ $unit ? __('Per :unit', ['unit' => $unit]) : __('Price') }}</th>
                            @if ($unit)
                                <th class="pb-num">{{ __('Pack price') }}</th>
                            @endif
                            <th class="pb-num">{{ __('30 days') }}</th>
                            <th class="pb-where__spark-col">{{ __('90 days') }}</th>
                            <th>{{ __('Checked') }}</th>
                            <th><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($page->inStock as $idx => $row)
                            <tr @class(['is-best' => $idx === 0 && $isGoodToBuy])>
                                <td class="pb-where__c-store">
                                    <div class="pb-where__store">
                                        {{ $row['store'] }}
                                        @if ($idx === 0 && $ranked)
                                            @if ($isGoodToBuy)
                                                <span class="pb-pill pb-pill--good" @if ($unit) title="{{ __('Lowest price per :unit', ['unit' => $unit]) }}" @endif>{{ __('Best value') }}</span>
                                            @else
                                                <span class="pb-pill pb-pill--fair" @if ($unit) title="{{ __('Lowest price per :unit', ['unit' => $unit]) }}" @endif>{{ __('Cheapest here') }}</span>
                                            @endif
                                        @endif
                                    </div>
                                    @if ($row['pack'])
                                        <div class="pb-where__pack">{{ $row['pack'] }}</div>
                                    @endif
                                </td>
                                <td class="pb-num pb-where__price pb-where__c-unit">
                                    {{ $row['hasVisiblePrice'] ? $row['unitPrice'] : __('Unavailable') }}
                                    @if ($page->showsCurrency($row))
                                        <span class="pb-where__currency">{{ $row['currency'] }}</span>
                                    @endif
                                </td>
                                @if ($unit)
                                    <td class="pb-num pb-where__c-pack" data-label="{{ __('Pack') }}">{{ $row['packPrice'] ?? '—' }}</td>
                                @endif
                                <td class="pb-num pb-where__c-delta" data-label="{{ __('30 days') }}">
                                    <span class="pb-list-delta pb-tone-{{ $row['delta30Tone'] }}">{{ $row['delta30'] ?? '—' }}</span>
                                </td>
                                <td class="pb-where__spark-col">
                                    @if ($row['sparkline'])
                                        <svg viewBox="0 0 100 28" width="96" height="28" aria-hidden="true" class="pb-spark pb-spark--{{ $row['delta30Tone'] }}">
                                            <path d="{{ $row['sparkline'] }}" />
                                        </svg>
                                        <span class="sr-only">{{ $row['delta30'] ? __('Price change in the last 30 days: :delta', ['delta' => $row['delta30']]) : __('No price change in the last 30 days') }}</span>
                                    @endif
                                </td>
                                <td class="pb-where__checked pb-where__c-checked">
                                    @if ($row['stale'])
                                        <span class="pb-pill pb-pill--health">
                                            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ $row['checkedAgo'] ?? __('Never') }}
                                        </span>
                                    @else
                                        {{ $row['checkedAgo'] }}
                                    @endif
                                </td>
                                <td class="pb-where__c-actions">
                                    <div class="pb-where__actions">
                                        @if ($row['url'])
                                            <a
                                                href="{{ $row['url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                @class(['pb-btn-neutral', 'pb-btn-buy' => $idx === 0 && $isGoodToBuy])
                                                aria-label="{{ __('Buy at :store', ['store' => $row['store']]) }}"
                                            >{{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" /></a>
                                        @endif
                                        @if ($row['urlId'])
                                            @include('filament.resources.product-resource.widgets.where-to-buy-menu', ['urlId' => $row['urlId'], 'store' => $row['store']])
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($page->outOfStock !== [])
            <details class="pb-where__oos">
                <summary>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="pb-where__oos-chevron h-4 w-4" />
                    {{ __('Out of stock') }}
                    <span class="pb-pill pb-pill--fair">{{ trans_choice(':count listing|:count listings', count($page->outOfStock), ['count' => count($page->outOfStock)]) }}</span>
                </summary>
                <div class="pb-where__scroll">
                    <table class="pb-where__table is-oos">
                        <tbody>
                            @foreach ($page->outOfStock as $row)
                                <tr>
                                    <td class="pb-where__c-store">
                                        <div class="pb-where__store">{{ $row['store'] }}</div>
                                        @if ($row['pack'])
                                            <div class="pb-where__pack">{{ $row['pack'] }}</div>
                                        @endif
                                    </td>
                                    <td class="pb-num pb-where__c-unit">
                                        {{ $row['hasVisiblePrice'] ? $row['unitPrice'] : '—' }}
                                        @if ($page->showsCurrency($row))
                                            <span class="pb-where__currency">{{ $row['currency'] }}</span>
                                        @endif
                                    </td>
                                    @if ($unit)
                                        <td class="pb-num pb-where__c-pack" data-label="{{ __('Pack') }}">{{ $row['hasVisiblePrice'] ? ($row['packPrice'] ?? '—') : '—' }}</td>
                                    @endif
                                    {{-- On a phone the stock label takes the place of the 30-day change, which an out-of-stock row does not have. --}}
                                    <td class="pb-where__c-delta"><span class="pb-pill pb-pill--fair">{{ __($row['cache']->getStockStatusLabel()) }}</span></td>
                                    <td class="pb-where__c-actions">
                                        <div class="pb-where__actions">
                                            @if ($row['url'])
                                                <a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer" class="pb-btn-neutral">{{ __('View') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" /></a>
                                            @endif
                                            @if ($row['urlId'])
                                                @include('filament.resources.product-resource.widgets.where-to-buy-menu', ['urlId' => $row['urlId'], 'store' => $row['store']])
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
