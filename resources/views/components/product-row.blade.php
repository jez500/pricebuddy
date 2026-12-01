@props(['product', 'draggable' => false])
@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $card = ProductCardDto::for($product);
    $latestPrice = $card->latestPrice;
@endphp
{{-- The list view of the watchlist: one product in one row. It shows the same data as the card, without the meter and the compare dialog. --}}
<article {{ $attributes->merge(['class' => 'pb-dash-item']) }}>
    {{-- As on the card, the thumbnail is also the drag handle. --}}
    <x-product-thumb
        :product="$product"
        :x-sortable-handle="$draggable"
        @class(['pb-card__drag' => $draggable])
    />
    <div class="pb-dash-item__text">
        <a href="{{ $product->view_url }}" class="pb-dash-item__title" title="{{ $product->title }}">{{ $product->title }}</a>
        @if ($latestPrice)
            <div class="pb-dash-item__meta">
                {{ '@'.$latestPrice->getStoreName() }}
                @if ($latestPrice->isUnavailable())
                    · {{ __($latestPrice->getStockStatusLabel()) }}
                @endif
            </div>
        @endif
    </div>
    @if ($card->sparkline)
        <svg viewBox="0 0 100 28" width="80" height="24" aria-hidden="true" class="pb-spark pb-spark--{{ $card->priceTone }} pb-dash-item__spark">
            <path d="{{ $card->sparkline }}" />
        </svg>
    @endif
    <div class="pb-dash-item__price">
        <x-product-price-short :price="$latestPrice" />
        <x-verdict-pill :card="$card" />
    </div>
</article>
