@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $product = $getRecord();
    $card = ProductCardDto::for($product);
@endphp
<div class="pb-list-product">
    <div class="pb-list-product__thumb">
        <x-product-image :product="$product" />
    </div>
    <div class="min-w-0">
        <div class="pb-list-product__title" title="{{ $product->title }}">{{ $product->title }}</div>
        <div class="pb-list-product__pills">
            @foreach ($product->tags as $tag)
                <span class="pb-pill pb-pill--tag">{{ $tag->name }}</span>
            @endforeach
            @if ($card->alertText)
                <span class="pb-pill pb-pill--alert">{{ $card->alertText }}</span>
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
