@php
    use App\Dto\ProductCardDto;
    use App\Filament\Resources\ProductResource;
@endphp

<section class="pb-panel pb-dash-deals" aria-labelledby="pb-buy-now" wire:key="section-buy_now">
    <div class="pb-dash-panel__head">
        <div>
            <p class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--good">
                <x-filament::icon icon="heroicon-o-arrow-trending-down" class="h-4 w-4" />{{ __('Good to buy now') }}
            </p>
            @if ($summary['count'] > 0)
                <h2 id="pb-buy-now" class="pb-dash-panel__title">
                    {{ trans_choice(':count good deal right now|:count good deals right now', $summary['count'], ['count' => $summary['count']]) }}
                </h2>
                @if ($summary['savings'] > 0)
                    <p class="pb-panel__sub">
                        {{-- The saving compares unit prices, so a multi-pack counts once per unit. --}}
                        {!! __('Added together, their unit prices are :amount than their average prices.', ['amount' => '<strong class="pb-dash-deals__saving">'.e(__(':amount less', ['amount' => $summary['savingsFormatted']])).'</strong>']) !!}
                    </p>
                @endif
            @else
                <h2 id="pb-buy-now" class="pb-dash-panel__title">{{ __('No good deals right now') }}</h2>
                <p class="pb-panel__sub">{{ __('PriceBuddy shows a product here when its verdict is a good or great price and a store has it in stock.') }}</p>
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
        @endphp
        <div class="pb-dash-deal" wire:key="deal-{{ $product->id }}">
            <span class="pb-dash-thumb">
                <img src="{{ $product->primary_image }}" alt="" loading="lazy" onerror="this.onerror=null;this.src='/images/placeholder.png';">
            </span>
            <div class="pb-dash-deal__text">
                <a href="{{ ProductResource::getUrl('view', ['record' => $product]) }}" class="pb-dash-deal__title">{{ $product->title }}</a>
                <div class="pb-dash-deal__store">{{ $price?->getStoreName() }}@if ($price?->hasPriceFactor()) · <x-price-factor-price :cache="$price" />@endif</div>
            </div>
            <x-verdict-pill :card="$card" />
            <div class="pb-dash-deal__price">
                <div class="pb-dash-deal__amount">{{ $price?->getUnitPriceFormatted() }}@if ($price?->hasPriceFactor())<span class="pb-list-unit"> / {{ $price->getUnitOfMeasure() }}</span>@endif</div>
                @if ($card->deltaText)
                    <div class="pb-dash-deal__delta pb-tone-flat">{{ $card->deltaText }}</div>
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
