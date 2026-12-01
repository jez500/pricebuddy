@props(['product', 'draggable' => false])
@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $card = ProductCardDto::for($product);
@endphp
{{-- The gallery view of the watchlist: the image, a short title and the price. The 90-day price line is the strip at the bottom. --}}
<article {{ $attributes->merge(['class' => 'pb-dash-tile']) }}>
    {{-- As on the card, the thumbnail is also the drag handle. --}}
    <x-product-thumb
        :product="$product"
        size="lg"
        :x-sortable-handle="$draggable"
        @class(['pb-dash-tile__thumb', 'pb-card__drag' => $draggable])
    />
    <div class="pb-dash-tile__body">
        <a href="{{ $product->view_url }}" class="pb-dash-tile__title" title="{{ $product->title }}">{{ $product->title }}</a>
        <div>
            <x-product-price-short :price="$card->latestPrice" />
            {{-- An unavailable listing can keep its last price. The stock status says so, as in the list view. --}}
            @if ($card->latestPrice?->hasVisiblePrice() && $card->latestPrice->isUnavailable())
                <div class="pb-dash-tile__stock">{{ __($card->latestPrice->getStockStatusLabel()) }}</div>
            @endif
        </div>
    </div>
    @if ($card->sparkline)
        <svg viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true" class="pb-spark pb-spark--{{ $card->priceTone }} pb-dash-tile__spark">
            <path d="{{ $card->sparkline }}" vector-effect="non-scaling-stroke" />
        </svg>
    @endif
</article>
