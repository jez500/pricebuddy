@props(['price'])
{{-- The price in the list and gallery views of the watchlist: the unit price and its unit, or "Unavailable". --}}
@php
    /** @var \App\Dto\PriceCacheDto|null $price */
@endphp
@if ($price?->hasVisiblePrice())
    <span class="pb-dash-price">
        <span class="pb-dash-price__amount">{{ $price->getUnitPriceFormatted() }}<x-price-breakdown-marker :text="$price->getPriceBreakdownText()" /></span>
        @if ($price->hasPriceFactor())
            <span class="pb-dash-price__per">{{ __('per :unit', ['unit' => $price->getUnitOfMeasure()]) }}</span>
        @endif
    </span>
@else
    <span class="pb-dash-price pb-dash-price--none">{{ __('Unavailable') }}</span>
@endif
