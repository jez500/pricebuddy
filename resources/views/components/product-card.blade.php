@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $card = ProductCardDto::for($product);
    $latestPrice = $card->latestPrice;
    $modalId = 'compare-'.$product->id.'-'.$placement;
@endphp
{{-- The verdict sets the colour of the pill and the meter dot. The footer gives the reason for the verdict. The text that compares the price with the average stays neutral. --}}
<article {{ $attributes->merge(['class' => 'pb-card']) }}>
    <div class="pb-card__head">
        <a
            href="{{ $product->view_url }}"
            @class(['pb-card__thumb', 'cursor-grab' => $draggable])
            @if ($draggable) x-sortable-handle @endif
            tabindex="-1"
        >
            <x-product-image :product="$product" />
        </a>
        <div class="pb-card__heading">
            <a href="{{ $product->view_url }}" class="pb-card__title" title="{{ $product->title }}">{{ $product->title }}</a>
            <div class="pb-card__meta">
                {{ trans_choice(':count store|:count stores', $card->storeCount, ['count' => $card->storeCount]) }}
                @if ($card->checkedAgo)
                    · {{ __('checked :ago', ['ago' => $card->checkedAgo]) }}
                @endif
            </div>
        </div>
        <x-verdict-pill :card="$card" />
    </div>

    <div class="pb-card__price-row">
        <div class="min-w-0">
            @if ($latestPrice?->hasVisiblePrice())
                <div class="pb-card__price-line">
                    <span class="pb-card__price">{{ $latestPrice->getUnitPriceFormatted() }}<x-price-breakdown-marker :text="$latestPrice->getPriceBreakdownText()" /></span>
                    <span class="pb-card__per">
                        @if ($latestPrice->hasPriceFactor())
                            {{ __('per :unit', ['unit' => $latestPrice->getUnitOfMeasure()]) }}
                        @endif
                        {{ '@'.$latestPrice->getStoreName() }}
                    </span>
                </div>
                @if ($latestPrice->hasPriceFactor())
                    <div class="pb-card__pack"><x-price-factor-price :cache="$latestPrice" /></div>
                @endif
                <x-original-price :cache="$latestPrice" class="pb-card__pack" />
            @else
                <span class="pb-card__unavailable">{{ __('Unavailable') }}</span>
            @endif
            @if ($card->deltaText && $card->hasRange)
                <div class="pb-card__pack pb-card__delta-line pb-tone-flat">{{ $card->deltaText }}</div>
            @endif
        </div>
    </div>

    @if ($card->hasRange)
        <div class="pb-card__meter-wrap">
            <div
                class="pb-meter"
                role="img"
                aria-label="{{ __('Today :price, range :low to :high, average :avg', ['price' => $latestPrice?->getUnitPriceFormatted(), 'low' => $card->low, 'high' => $card->high, 'avg' => $card->avg]) }}"
            >
                <span class="pb-meter__avg" style="left: {{ $card->avgPosition }}%"></span>
                <span class="pb-meter__dot pb-meter__dot--{{ $card->verdictColour }}" style="left: {{ $card->pricePosition }}%"></span>
            </div>
            <div class="pb-meter__labels">
                <span>{{ __('Low') }} {{ $card->low }}</span>
                <span>{{ __('Avg') }} {{ $card->avg }}</span>
                <span>{{ __('High') }} {{ $card->high }}</span>
            </div>
            @if ($card->outlierCount > 0)
                <p class="pb-meter__note">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ trans_choice(':count unusual price left out of the range|:count unusual prices left out of the range', $card->outlierCount, ['count' => $card->outlierCount]) }}
                </p>
            @endif
        </div>
    @elseif ($card->low)
        {{-- With one price, or the same price every day, a meter would show nothing. When the meter left out unusual prices, the price was not always the same. --}}
        <div class="pb-card__meter-wrap">
            <p class="pb-meter__flat">
                {{ $card->outlierCount > 0 ? __('Usually :price', ['price' => $card->low]) : __('Always :price so far', ['price' => $card->low]) }}
            </p>
            @if ($card->outlierCount > 0)
                <p class="pb-meter__note">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ trans_choice(':count unusual price left out of the range|:count unusual prices left out of the range', $card->outlierCount, ['count' => $card->outlierCount]) }}
                </p>
            @endif
        </div>
    @endif

    @if ($card->alertText || $card->failedListingCount > 0 || $product->paused || $latestPrice?->isUnavailable())
        <div class="pb-card__pills">
            @if ($card->alertText)
                <span class="pb-pill pb-pill--alert">
                    <x-filament::icon icon="heroicon-m-bell" class="h-3.5 w-3.5" />{{ $card->alertText }}
                </span>
            @endif
            @if ($card->failedListingCount > 0)
                <span class="pb-pill pb-pill--health">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ trans_choice(':count listing failed|:count listings failed', $card->failedListingCount, ['count' => $card->failedListingCount]) }}
                </span>
            @endif
            @if ($latestPrice?->isUnavailable())
                <span class="pb-pill pb-pill--fair">{{ __($latestPrice->getStockStatusLabel()) }}</span>
            @endif
            @if ($product->paused)
                <span class="pb-pill pb-pill--fair">
                    <x-filament::icon icon="heroicon-m-pause" class="h-3.5 w-3.5" />{{ __('Paused') }}
                </span>
            @endif
        </div>
    @endif

    <div class="pb-card__foot">
        <span class="pb-card__summary pb-tone-flat">{{ $card->verdictReason }}</span>

        <x-filament::modal :id="$modalId" width="xl" :aria-labelledby="$modalId.'-heading'" class="pb-compare-modal">
            <x-slot name="header">
                <div class="pb-compare-modal__head">
                    <div class="pb-compare-modal__thumb">
                        <x-product-image :product="$product" />
                    </div>
                    <div class="pb-compare-modal__heading">
                        <h2 id="{{ $modalId }}-heading" class="pb-compare-modal__title">{{ $product->title }}</h2>
                        <div class="pb-compare-modal__meta">
                            <x-verdict-pill :card="$card" />
                            @if ($card->deltaText)
                                <span class="pb-compare-modal__delta pb-tone-flat">{{ $card->deltaText }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </x-slot>

            <x-slot name="trigger">
                <button
                    type="button"
                    class="pb-btn-neutral pb-card__listings"
                    aria-haspopup="dialog"
                    aria-label="{{ trans_choice('Compare :count listing for :title|Compare :count listings for :title', $card->listingCount, ['count' => $card->listingCount, 'title' => $product->title]) }}"
                >
                    <x-filament::icon icon="heroicon-m-queue-list" class="h-4 w-4" />{{ trans_choice(':count listing|:count listings', $card->listingCount, ['count' => $card->listingCount]) }}
                </button>
            </x-slot>

            @livewire('product-card-detail', ['product' => $product, 'showNextCheck' => false, 'compare' => true, 'lazy' => true], key('product-compare-'.$modalId))
        </x-filament::modal>

        @if ($latestPrice?->getUrl())
            <a
                href="{{ $latestPrice->getUrl() }}"
                target="_blank"
                rel="noopener noreferrer"
                @class(['pb-btn-neutral', 'pb-btn-buy' => $card->isGoodToBuy])
                aria-label="{{ __('Buy :title at :store', ['title' => $product->title, 'store' => $latestPrice->getStoreName()]) }}"
            >
                {{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
            </a>
        @endif
    </div>
</article>
