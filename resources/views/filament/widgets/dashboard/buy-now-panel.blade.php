@php
    use App\Dto\ProductCardDto;
    use App\Filament\Resources\ProductResource;
    use App\Services\Helpers\CurrencyHelper;
@endphp

<section class="pb-panel pb-dash-deals" aria-labelledby="pb-buy-now" wire:key="section-buy_now">
    <div class="pb-dash-panel__head">
        <div>
            <p class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--good">
                <x-filament::icon icon="heroicon-o-arrow-trending-down" class="h-4 w-4" />{{ __('Good to buy now') }}
            </p>
            @if ($summary['count'] > 0)
                <h2 id="pb-buy-now" class="pb-dash-panel__title">
                    {{ trans_choice(':count product is below its usual price|:count products are below their usual price', $summary['count'], ['count' => $summary['count']]) }}
                </h2>
                @if ($summary['savings'] > 0)
                    <p class="pb-panel__sub">
                        {!! __('Together they cost :amount than their 12-month averages.', ['amount' => '<strong class="pb-dash-deals__saving">'.e(__(':amount less', ['amount' => $summary['savingsFormatted']])).'</strong>']) !!}
                    </p>
                @endif
            @else
                <h2 id="pb-buy-now" class="pb-dash-panel__title">{{ __('No product is below its usual price') }}</h2>
                <p class="pb-panel__sub">{{ __('PriceBuddy shows deals here when a price falls below its average.') }}</p>
            @endif
        </div>
        @if ($summary['count'] > 0)
            <a href="{{ ProductResource::getUrl('index', ['activeTab' => 'good']) }}" class="pb-btn-neutral">
                {{ __('See all deals') }}<x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4" />
            </a>
        @endif
    </div>

    @foreach ($products as $product)
        @php
            $card = ProductCardDto::for($product);
            $price = $card->latestPrice;
            $saving = $product->getPriceCacheAggregate('avg') - $product->current_price;
        @endphp
        <div class="pb-dash-deal" wire:key="deal-{{ $product->id }}">
            <span class="pb-dash-thumb">
                <img src="{{ $product->primary_image }}" alt="" loading="lazy" onerror="this.onerror=null;this.src='/images/placeholder.png';">
            </span>
            <div class="pb-dash-deal__text">
                <a href="{{ ProductResource::getUrl('view', ['record' => $product]) }}" class="pb-dash-deal__title">{{ $product->title }}</a>
                <div class="pb-dash-deal__store">{{ $price?->getStoreName() }}@if ($price?->hasPriceFactor()) · {{ $price->getUnitPriceFormatted() }} {{ __('per :unit', ['unit' => $price->getUnitOfMeasure()]) }}@endif</div>
            </div>
            @if ($card->verdict)
                <span class="pb-pill pb-pill--{{ $card->verdictTone }}" title="{{ $card->verdict }}">{{ $card->verdictLabel }}</span>
            @endif
            <div class="pb-dash-deal__price">
                <div class="pb-dash-deal__amount">{{ $price?->getPriceFormatted() }}</div>
                @if ($saving > 0)
                    <div class="pb-dash-deal__delta">−{{ CurrencyHelper::toString($saving, 2, $price?->getLocale(), $price?->getCurrency()) }} {{ __('vs avg') }}</div>
                @endif
            </div>
            @if ($price?->getUrl())
                <a href="{{ $price->getUrl() }}" target="_blank" rel="noopener noreferrer" class="pb-btn-neutral pb-btn-buy"
                   aria-label="{{ __('Buy :title at :store', ['title' => $product->title, 'store' => $price->getStoreName()]) }}">
                    {{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
                </a>
            @endif
        </div>
    @endforeach
</section>
