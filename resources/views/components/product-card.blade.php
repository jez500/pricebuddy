@php
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $card = ProductCardDto::fromProduct($product);
    $latestPrice = $card->latestPrice;
    // Filament colour name for the verdict. Tests and the old badge use it.
    $verdictColor = match ($card->verdictTone) {
        'great', 'good' => 'success',
        'pricey', 'wait' => 'danger',
        default => 'gray',
    };
    // The summary and the delta: teal for a good buy, rose for a bad price, muted otherwise.
    $summaryTone = in_array($card->priceTone, ['good', 'bad'], true) ? $card->priceTone : 'muted';
    $modalId = 'compare-'.$product->id.'-'.($draggable ? 'grid' : 'section');
@endphp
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
        @if ($card->verdict)
            <span
                class="pb-pill pb-pill--{{ $card->verdictTone }}"
                data-verdict-color="{{ $verdictColor }}"
                data-verdict-tone="{{ $card->verdictTone }}"
                title="{{ $card->verdict }}"
            >{{ $card->verdictLabel }}</span>
        @endif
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
            @if ($card->deltaText)
                <div class="pb-card__pack pb-card__delta-line pb-tone-{{ $summaryTone }}">{{ $card->deltaText }}</div>
            @endif
        </div>
    </div>

    @if ($card->low && $card->high)
        <div class="pb-card__meter-wrap">
            <div
                class="pb-meter"
                role="img"
                aria-label="{{ __('Today :price, range :low to :high, average :avg', ['price' => $latestPrice?->getPriceFormatted(), 'low' => $card->low, 'high' => $card->high, 'avg' => $card->avg]) }}"
            >
                <span class="pb-meter__avg" style="left: {{ $card->avgPosition }}%"></span>
                <span class="pb-meter__dot pb-meter__dot--{{ $card->meterTone }}" style="left: {{ $card->pricePosition }}%"></span>
            </div>
            <div class="pb-meter__labels">
                <span>{{ __('Low') }} {{ $card->low }}</span>
                <span>{{ __('Avg') }} {{ $card->avg }}</span>
                <span>{{ __('High') }} {{ $card->high }}</span>
            </div>
        </div>
    @endif

    @if ($card->alertText || $card->hasScrapeError || $product->paused || $latestPrice?->isUnavailable())
        <div class="pb-card__pills">
            @if ($card->alertText)
                <span class="pb-pill pb-pill--alert">
                    <x-filament::icon icon="heroicon-m-bell" class="h-3.5 w-3.5" />{{ $card->alertText }}
                </span>
            @endif
            @if ($card->hasScrapeError)
                <span class="pb-pill pb-pill--health" title="{{ __('One or more urls failed last scrape') }}">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />{{ __('Scrape error') }}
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
        <span class="pb-card__summary pb-tone-{{ $summaryTone }}">{{ $card->meterSummary }}</span>

        <x-filament::modal :id="$modalId" width="xl" :aria-labelledby="$modalId.'-heading'" class="pb-compare-modal">
            <x-slot name="header">
                <div class="pb-compare-modal__head">
                    <div class="pb-compare-modal__thumb">
                        <x-product-image :product="$product" />
                    </div>
                    <div class="pb-compare-modal__heading">
                        <h2 id="{{ $modalId }}-heading" class="pb-compare-modal__title">{{ $product->title }}</h2>
                        <div class="pb-compare-modal__meta">
                            @if ($card->verdict)
                                <span class="pb-pill pb-pill--{{ $card->verdictTone }}" title="{{ $card->verdict }}">{{ $card->verdictLabel }}</span>
                            @endif
                            @if ($card->deltaText)
                                <span class="pb-compare-modal__delta pb-tone-{{ $card->priceTone }}">{{ $card->deltaText }}</span>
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
                    aria-label="{{ __('Compare prices at :count stores for :title', ['count' => $card->storeCount, 'title' => $product->title]) }}"
                >
                    <x-filament::icon icon="heroicon-m-queue-list" class="h-4 w-4" />{{ trans_choice(':count listing|:count listings', $card->storeCount, ['count' => $card->storeCount]) }}
                </button>
            </x-slot>

            @livewire('product-card-detail', ['product' => $product, 'showNextCheck' => false, 'compare' => true], key('product-compare-'.$modalId))
        </x-filament::modal>

        @if ($latestPrice?->getUrl())
            <a
                href="{{ $latestPrice->getUrl() }}"
                target="_blank"
                rel="noopener noreferrer"
                class="pb-btn-neutral"
                aria-label="{{ __('Buy :title at :store', ['title' => $product->title, 'store' => $latestPrice->getStoreName()]) }}"
            >
                {{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
            </a>
        @endif
    </div>
</article>
