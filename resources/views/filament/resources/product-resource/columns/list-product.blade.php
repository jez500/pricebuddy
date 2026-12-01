@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $product = $getRecord();
    $card = ProductCardDto::for($product);
@endphp
<div class="pb-list-product">
    {{-- The table row is a link to the product already. --}}
    <x-product-thumb :product="$product" size="sm" :link="false" />
    <div class="min-w-0">
        <div class="pb-list-product__title" title="{{ $product->title }}">{{ $product->title }}</div>
        <div class="pb-list-product__meta">
            {{ trans_choice(':count store|:count stores', $card->storeCount, ['count' => $card->storeCount]) }}
            @if ($card->checkedAgo)
                · {{ __('checked :ago', ['ago' => $card->checkedAgo]) }}
            @endif
        </div>
        {{-- On a phone the price columns are hidden, so the price and the verdict show here. --}}
        <div class="pb-list-product__mobile">
            @if ($card->latestPrice?->hasVisiblePrice())
                <span class="pb-list-price">{{ $card->latestPrice->getUnitPriceFormatted() }}@if ($card->latestPrice->hasPriceFactor())<span class="pb-list-unit"> / {{ $card->latestPrice->getUnitOfMeasure() }}</span>@endif</span>
            @endif
            @if ($card->deltaPercent)
                <span class="pb-list-delta pb-tone-{{ $card->priceTone }}">{{ $card->deltaPercent }}</span>
            @endif
            <x-verdict-pill :card="$card" />
        </div>
        <div class="pb-list-product__pills">
            @foreach ($product->tags as $tag)
                <span class="pb-pill pb-pill--tag">{{ $tag->name }}</span>
            @endforeach
            @if ($card->alertText)
                <span class="pb-pill pb-pill--{{ $product->is_notified_price ? 'alert' : 'fair' }}">{{ $card->alertText }}</span>
            @endif
            @if ($card->failedListingCount > 0)
                <span class="pb-pill pb-pill--health">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3 w-3" />
                    {{ trans_choice(':count listing failed|:count listings failed', $card->failedListingCount, ['count' => $card->failedListingCount]) }}
                </span>
            @endif
            @if ($product->paused)
                <span class="pb-pill pb-pill--fair">{{ __('Paused') }}</span>
            @endif
        </div>
    </div>
</div>
