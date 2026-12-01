@php
    use App\Dto\PriceCacheDto;
    use App\Dto\ProductCardDto;

    /** @var \App\Models\Product $product */
    $card = ProductCardDto::fromProduct($product);
    $prices = $product->getPriceCache();
    // Listings in two currencies are not ranked, so none of them is the cheapest.
    $ranked = PriceCacheDto::verdictCurrency($prices) !== null;
    $nextCheck = $product->nextCheckShortLabel() ?? ($product->paused ? __('Paused') : null);
@endphp
<div class="pb-compare">
    <ul class="pb-compare__list">
        @foreach ($prices as $idx => $cache)
            <li @class(['pb-compare__row', 'is-cheapest' => $ranked && $idx === 0 && ! $cache->isUnavailable(), 'is-unavailable' => $cache->isUnavailable()])>
                <x-filament::icon
                    :icon="$cache->getTrendIcon()"
                    @class([
                        'pb-compare__trend h-4 w-4',
                        'pb-tone-good' => in_array($cache->getTrend(), ['down', 'lowest'], true),
                        'pb-tone-bad' => $cache->getTrend() === 'up',
                        'pb-tone-flat' => ! in_array($cache->getTrend(), ['down', 'lowest', 'up'], true),
                    ])
                />
                <div class="pb-compare__store">
                    <div class="pb-compare__store-name">{{ $cache->getStoreName() }}</div>
                    <div class="pb-compare__badges">
                        @if ($ranked && $idx === 0 && ! $cache->isUnavailable())
                            <span class="pb-pill pb-pill--good">{{ __('Cheapest') }}</span>
                        @endif
                        @if ($cache->isUnavailable())
                            <span class="pb-pill pb-pill--fair">{{ __($cache->getStockStatusLabel()) }}</span>
                        @endif
                        @if (! $cache->isLastScrapeSuccessful())
                            <span class="pb-pill pb-pill--health">{{ __('Check failed') }}</span>
                        @endif
                    </div>
                </div>
                <div class="pb-compare__price">
                    @if ($cache->hasVisiblePrice())
                        <div class="pb-compare__amount">{{ $cache->getUnitPriceFormatted() }}<x-price-breakdown-marker :text="$cache->getPriceBreakdownText()" /></div>
                        @if ($cache->hasPriceFactor())
                            <div class="pb-compare__unit">
                                {{ __('per :unit', ['unit' => $cache->getUnitOfMeasure()]) }} · <x-price-factor-price :cache="$cache" />
                            </div>
                        @endif
                        <x-original-price :cache="$cache" class="pb-compare__unit" />
                    @else
                        <div class="pb-compare__amount pb-tone-flat">{{ __('Unavailable') }}</div>
                    @endif
                </div>
                @if ($cache->getUrl())
                    <a
                        href="{{ $cache->getUrl() }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="pb-btn-neutral"
                        aria-label="{{ __('Buy at :store', ['store' => $cache->getStoreName()]) }}"
                    >
                        {{ __('Buy') }}<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
                    </a>
                @endif
            </li>
        @endforeach
    </ul>

    <dl class="pb-compare__stats">
        <div><dt>{{ __('Low') }}</dt><dd>{{ $card->low ?? '—' }}</dd></div>
        <div><dt>{{ __('Average') }}</dt><dd>{{ $card->avg ?? '—' }}</dd></div>
        <div><dt>{{ __('High') }}</dt><dd>{{ $card->high ?? '—' }}</dd></div>
        <div><dt>{{ __('Next check') }}</dt><dd>{{ $nextCheck ?? '—' }}</dd></div>
    </dl>

    <div class="pb-compare__actions">
        {{ $this->addUrlAction }}
        {{ $this->fetchAction }}
        {{ $this->editAction }}
        {{ $this->deleteAction }}
        <a href="{{ $product->view_url }}" class="pb-btn-neutral pb-compare__open">
            {{ __('Open product page') }}<x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4" />
        </a>
    </div>

    <x-filament-actions::modals />
</div>
