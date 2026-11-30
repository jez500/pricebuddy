@php
    use App\Dto\ProductPageDto;

    /** @var \App\Models\Product $record */
    $record = $this->record;
    $page = ProductPageDto::fromProduct($record);
    // Show unit and pack prices when any listing is a pack, not only the first one.
    $packListing = collect([...$page->inStock, ...$page->outOfStock])->first(fn (array $row): bool => $row['cache']->hasPriceFactor());
    $unit = $packListing ? $packListing['cache']->getUnitOfMeasure() : null;
@endphp
<x-filament-widgets::widget>
    <section class="pb-panel pb-where" aria-labelledby="pb-where-heading">
        <header class="pb-panel__head">
            <div>
                <h2 id="pb-where-heading" class="pb-panel__title">{{ __('Where to buy') }}</h2>
                <p class="pb-panel__sub">
                    {{ $unit ? __('Sorted by price per :unit. Pack price is what you pay.', ['unit' => $unit]) : __('Sorted by price, in-stock listings first.') }}
                </p>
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
                            <tr @class(['is-best' => $idx === 0])>
                                <td>
                                    <div class="pb-where__store">{{ $row['store'] }}</div>
                                    @if ($row['pack'])
                                        <div class="pb-where__pack">{{ $row['pack'] }}</div>
                                    @endif
                                </td>
                                <td class="pb-num pb-where__price">
                                    {{ $row['hasVisiblePrice'] ? $row['unitPrice'] : __('Unavailable') }}
                                </td>
                                @if ($unit)
                                    <td class="pb-num">{{ $row['packPrice'] ?? '—' }}</td>
                                @endif
                                <td class="pb-num">
                                    <span class="pb-list-delta pb-tone-{{ $row['delta30Tone'] }}">{{ $row['delta30'] ?? '—' }}</span>
                                </td>
                                <td class="pb-where__spark-col">
                                    @if ($row['sparkline'])
                                        <svg viewBox="0 0 100 28" width="96" height="28" aria-hidden="true" class="pb-spark pb-spark--{{ $row['delta30Tone'] }}">
                                            <path d="{{ $row['sparkline'] }}" />
                                        </svg>
                                    @endif
                                </td>
                                <td class="pb-where__checked">
                                    @if ($row['stale'])
                                        <span class="pb-pill pb-pill--health">
                                            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ $row['checkedAgo'] ?? __('Never') }}
                                        </span>
                                    @else
                                        {{ $row['checkedAgo'] }}
                                    @endif
                                </td>
                                <td>
                                    <div class="pb-where__actions">
                                        @if ($row['url'])
                                            <a
                                                href="{{ $row['url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                @class(['pb-btn-neutral', 'pb-btn-buy' => $idx === 0])
                                                aria-label="{{ __('Buy at :store', ['store' => $row['store']]) }}"
                                            >{{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" /></a>
                                        @endif
                                        @if ($row['urlId'])
                                            {{ ($this->fetchAction)(['url' => $row['urlId']]) }}
                                            {{ ($this->editAction)(['url' => $row['urlId']]) }}
                                            {{ ($this->deleteAction)(['url' => $row['urlId']]) }}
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
                                    <td>
                                        <div class="pb-where__store">{{ $row['store'] }}</div>
                                        @if ($row['pack'])
                                            <div class="pb-where__pack">{{ $row['pack'] }}</div>
                                        @endif
                                    </td>
                                    <td class="pb-num">{{ $row['hasVisiblePrice'] ? $row['unitPrice'] : '—' }}</td>
                                    @if ($unit)
                                        <td class="pb-num">{{ $row['hasVisiblePrice'] ? ($row['packPrice'] ?? '—') : '—' }}</td>
                                    @endif
                                    <td><span class="pb-pill pb-pill--fair">{{ __($row['cache']->getStockStatusLabel()) }}</span></td>
                                    <td>
                                        <div class="pb-where__actions">
                                            @if ($row['url'])
                                                <a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer" class="pb-btn-neutral">{{ __('View') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" /></a>
                                            @endif
                                            @if ($row['urlId'])
                                                {{ ($this->fetchAction)(['url' => $row['urlId']]) }}
                                                {{ ($this->editAction)(['url' => $row['urlId']]) }}
                                                {{ ($this->deleteAction)(['url' => $row['urlId']]) }}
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
