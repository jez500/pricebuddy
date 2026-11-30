@php
    $latestPrice = \App\Dto\ProductCardDto::for($getRecord())->latestPrice;
@endphp
<div class="pb-list-num">
    @if ($latestPrice?->hasVisiblePrice())
        <div class="pb-list-price">
            {{ $latestPrice->getUnitPriceFormatted() }}@if ($latestPrice->hasPriceFactor())<span class="pb-list-unit"> / {{ $latestPrice->getUnitOfMeasure() }}</span>@endif
        </div>
        <div class="pb-list-muted">{{ $latestPrice->getStoreName() }}</div>
    @else
        <div class="pb-list-muted">{{ __('Unavailable') }}</div>
    @endif
</div>
