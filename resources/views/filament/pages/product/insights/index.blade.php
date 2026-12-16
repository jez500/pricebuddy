@php
    use App\Dto\PriceCacheDto;
    use App\Enums\Trend;
    use Illuminate\Support\Number;

    /** @var App\Models\Product $record */
    $insights = \App\Services\Insights\ProductInsights::for($record);
    // The verdict pill, its reason and the unusual-low flag come from the card, as on Overview.
    $card = \App\Dto\ProductCardDto::for($record);
    $page = \App\Dto\ProductPageDto::fromProduct($record);
    $converter = \App\Services\CurrencyConverter::new();
    $storeCurrencies = $record->urls->map(fn ($url) => $url->store?->currency)->filter()->unique();
    // Insights are built from converted prices when currency conversion is on. If a
    // store's currency has no rate its prices stay unconverted, so the amounts are not
    // all in the default currency and the old per-store label is kept.
    $currency = $converter->isEnabled() && $storeCurrencies->every(
        fn (string $iso): bool => strtoupper($iso) === $converter->targetCurrency() || $converter->shouldConvert($iso)
    )
        ? $converter->targetCurrency()
        : (PriceCacheDto::verdictCurrency($record->getPriceCache()) ?? $record->urls->first()?->store?->currency ?? 'USD');
    $money = fn ($value) => Number::currency((float) $value, in: $currency);
    // Only a user who can see the price history gets a link to the unusual prices in it.
    $unusualUrl = (auth()->user()?->can('update', $record) ?? false) ? $record->view_url.'?tab=history&unusual=1' : null;
@endphp

<div class="pb-ins">
    @if (! $insights->hasEnoughData)
        <section class="pb-panel pb-ins__empty">
            <p class="pb-ins__empty-title">{{ __('Not enough price history yet') }}</p>
            <p class="pb-panel__sub">{{ __('Insights appear once a few prices have been recorded.') }}</p>
        </section>
    @else
        {{-- Verdict strip --}}
        @php
            $score = $insights->dealScore;
            $heroTone = $card->verdictColour;
            // The listing behind the best price, to mark it when its store adjusts the page price.
            $bestCache = $record->getPriceCache()->first(fn (\App\Dto\PriceCacheDto $cache): bool => $cache->getStoreName() === $insights->bestStore
                && abs($cache->getUnitPrice() - (float) $insights->bestPrice) < 0.005);
        @endphp
        <section class="pb-panel pb-ins-hero pb-ins-hero--{{ $heroTone }}" aria-labelledby="pb-ins-verdict">
            <div class="pb-ins-hero__text">
                <div class="pb-ins-hero__eyebrow">
                    <x-verdict-pill :card="$card" />
                    <span>{{ __('Should I buy right now?') }}</span>
                    @if ($score->lowConfidence && $score->verdictKey !== 'unknown')
                        <span class="pb-pill pb-pill--health">{{ __('limited history') }}</span>
                    @endif
                </div>
                <h2 id="pb-ins-verdict" class="pb-ins-hero__headline">
                    {{ $card->verdictReason ?? __('Not enough price history yet') }}
                </h2>
            </div>
            <div class="pb-ins-hero__price">
                <div class="pb-ins-hero__amount">{{ $money($insights->bestPrice) }}@if ($bestCache?->hasPriceFactor())<span class="pb-list-unit"> / {{ $bestCache->getUnitOfMeasure() }}</span>@endif<x-price-breakdown-marker :text="$bestCache?->getPriceBreakdownText()" /></div>
                <div class="pb-panel__sub">{{ __('best at :store', ['store' => $insights->bestStore ?? '—']) }}</div>
            </div>
        </section>

        {{-- Stat tiles --}}
        @php $stats = $insights->stats; @endphp
        <div class="pb-ins__stats">
            <div class="pb-tile pb-tile--panel">
                <div class="pb-tile__label">{{ __('12-month low') }}</div>
                <div class="pb-tile__value">
                    {{ $money($stats->lowest) }}
                    @if ($page->lowestIsUnusual)
                        <x-unusual-flag :url="$unusualUrl" />
                    @endif
                </div>
                <div class="pb-tile__note">{{ $stats->lowestStore }} · {{ $stats->lowestDate ? \Illuminate\Support\Carbon::parse($stats->lowestDate)->isoFormat('D MMM YYYY') : '' }}</div>
            </div>
            <div class="pb-tile pb-tile--panel">
                <div class="pb-tile__label">{{ __('12-month high') }}</div>
                <div class="pb-tile__value">{{ $money($stats->highest) }}</div>
                <div class="pb-tile__note">{{ $stats->highestDate ? \Illuminate\Support\Carbon::parse($stats->highestDate)->format('j M Y') : '' }}</div>
            </div>
            <div class="pb-tile pb-tile--panel">
                <div class="pb-tile__label">{{ __('12-month average') }}</div>
                <div class="pb-tile__value">{{ $money($stats->average) }}</div>
                <div class="pb-tile__note">{{ __('best price each day') }}</div>
            </div>
            <div class="pb-tile pb-tile--panel">
                <div class="pb-tile__label">{{ __('Today vs average') }}</div>
                {{-- Neutral, as on Overview: the verdict pill carries the colour. --}}
                <div class="pb-tile__value pb-tone-flat">
                    {{ $stats->percentVsAverage > 0 ? '+' : '' }}{{ (int) $stats->percentVsAverage }}%
                </div>
                <div class="pb-tile__note">{{ $money(abs($stats->current - $stats->average)) }} {{ $stats->percentVsAverage <= 0 ? __('below average') : __('above average') }}</div>
            </div>
        </div>

        {{-- Per-store chart --}}
        <div
            class="pb-chart-scroll"
            x-data
            x-init="
                let tries = 0;
                const interval = setInterval(() => {
                    const content = $el.querySelector('.fi-section-content');
                    if (content && content.scrollWidth > content.clientWidth + 4) {
                        content.scrollLeft = content.scrollWidth;
                        clearInterval(interval);
                    }
                    if (++tries > 20) clearInterval(interval);
                }, 300);
            "
        >
            @livewire(\App\Filament\Resources\ProductResource\Widgets\PriceHistoryChart::class, ['record' => $record, 'lazy' => true])
        </div>

        <div class="pb-ins__grid">

            {{-- Distribution --}}
            @php $dist = $insights->distribution; $maxCount = max(1, collect($dist->bins)->max('count')); @endphp
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title">{{ __('How often is it this cheap?') }}</h3>
                <p class="pb-panel__sub">{{ __('Days at each price.') }}</p>
                <div class="pb-ins-bars" aria-hidden="true">
                    @foreach ($dist->bins as $bin)
                        <div @class(['pb-ins-bars__bar', 'is-current is-'.$card->verdictColour => $bin['isCurrent']])
                             style="height: {{ max(4, (int) round($bin['count'] / $maxCount * 100)) }}%"
                             title="{{ $money($bin['min']) }}–{{ $money($bin['max']) }}: {{ $bin['count'] }}"></div>
                    @endforeach
                </div>
                <ul class="sr-only">
                    @foreach ($dist->bins as $bin)
                        <li>{{ trans_choice(':from to :to: :count day|:from to :to: :count days', $bin['count'], ['from' => $money($bin['min']), 'to' => $money($bin['max']), 'count' => $bin['count']]) }}{{ $bin['isCurrent'] ? ' ('.__("today's price").')' : '' }}</li>
                    @endforeach
                </ul>
                <p class="pb-ins-card__note">
                    <span class="pb-ins-card__key pb-ins-card__key--{{ $card->verdictColour }}"></span>{{ __("Today's band, reached on :pct% of days.", ['pct' => $dist->currentBinPercent]) }}
                </p>
            </section>

            {{-- Store share. Each bar uses the store's line colour from the chart. --}}
            @php $chartUrlIds = $record->getPriceHistoryCached('unit_price')->keys()->map(fn ($id): int => (int) $id)->all(); @endphp
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title">{{ __('Which store is usually cheaper?') }}</h3>
                <p class="pb-panel__sub">{{ __('Share of days each store had the best price.') }}</p>
                <div class="pb-ins-share">
                    @foreach ($insights->storeShowdown as $store)
                        <div class="pb-ins-share__row">
                            <span @class(['pb-ins-share__name', 'is-best' => $store->isCheapestToday])>{{ $store->storeName }}</span>
                            <span class="pb-ins-share__track">
                                <span class="pb-ins-share__fill" style="width: {{ (int) round($store->winRate * 100) }}%; background: rgb({{ $store->urlId !== null ? \App\Filament\Resources\ProductResource\Widgets\PriceHistoryChart::storeColor($store->urlId, $chartUrlIds) : \App\Services\Helpers\ColorHelper::rgbChannels(\Filament\Support\Colors\Color::Gray[500]) }})"></span>
                            </span>
                            <span class="pb-ins-share__pct">{{ (int) round($store->winRate * 100) }}%</span>
                            <span class="pb-ins-share__price">{{ $money($store->currentPrice) }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Target --}}
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title pb-ins-card__title--alert">
                    <x-filament::icon icon="heroicon-m-bell" class="h-4 w-4" />{{ __('Your target') }}
                </h3>
                @if ($insights->targetTracker)
                    @php $t = $insights->targetTracker; @endphp
                    <p class="pb-panel__sub">
                        @if ($t->current > 0)
                            {{ __('Now') }} <b>{{ $money($t->current) }}</b> ·
                        @else
                            {{ __('No listing in stock') }} ·
                        @endif
                        {{ __('target') }} <b class="pb-ins-alert-text">{{ $money($t->target) }}</b>
                    </p>
                    <div class="pb-ins-progress" role="progressbar" aria-label="{{ __('Progress to the target') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $t->progressPercent }}"><div style="width: {{ $t->progressPercent }}%"></div></div>
                    <p class="pb-ins-card__note">
                        {{ __('Reached on :pct% of days', ['pct' => $t->hitPercent]) }}{{ $t->lastHitDate ? ', '.__('last on :date', ['date' => \Illuminate\Support\Carbon::parse($t->lastHitDate)->format('j M Y')]) : '' }}.
                    </p>
                @elseif ((float) $record->notify_price > 0)
                    <p class="pb-panel__sub">{{ __('target') }} <b class="pb-ins-alert-text">{{ $money($record->notify_price) }}</b></p>
                    <p class="pb-ins-card__note">{{ __('Progress shows after the next price check.') }}</p>
                @elseif ((float) $record->notify_percent > 0)
                    <p class="pb-ins-card__note">{{ __('Your alert is set at :percent% off the first price. Set a target price to track how close deals get.', ['percent' => (float) $record->notify_percent]) }}</p>
                @else
                    <p class="pb-ins-card__note">{{ __('Set a target price on this product to track how close deals get.') }}</p>
                @endif
            </section>

            {{-- Recent changes --}}
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title">{{ __('Recent price changes') }}</h3>
                <p class="pb-panel__sub">{{ __('Newest first.') }}</p>
                <div class="pb-ins-changes">
                    @forelse ($insights->dropEvents as $event)
                        <div class="pb-ins-changes__row">
                            <x-filament::icon
                                :icon="$event->isDrop ? 'heroicon-m-arrow-trending-down' : 'heroicon-m-arrow-trending-up'"
                                @class(['h-4 w-4', 'pb-tone-good' => $event->isDrop, 'pb-tone-bad' => ! $event->isDrop])
                            />
                            <span class="pb-ins-changes__store">{{ $event->storeName }}</span>
                            <span @class(['pb-ins-changes__amount', 'pb-tone-good' => $event->isDrop, 'pb-tone-bad' => ! $event->isDrop])>
                                {{ $money($event->change) }} ({{ $event->changePercent > 0 ? '+' : '' }}{{ $event->changePercent }}%)
                            </span>
                            <span class="pb-ins-changes__when">{{ \Illuminate\Support\Carbon::parse($event->date)->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true) }}</span>
                        </div>
                    @empty
                        <p class="pb-ins-card__note">{{ __('No notable price moves recently.') }}</p>
                    @endforelse
                </div>
            </section>

            {{-- Stock over time: gray, never the price colours --}}
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title">{{ __('In stock over time') }}</h3>
                <p class="pb-panel__sub">{{ __('Filled means in stock at that check.') }}</p>
                @foreach ($insights->availability as $avail)
                    @php $segTotal = max(1, collect($avail->segments)->sum('days')); @endphp
                    <div class="pb-ins-stock">
                        <div class="pb-ins-stock__head">
                            <span>{{ $avail->storeName }}</span><span>{{ (int) $avail->inStockPercent }}% {{ __('in stock') }}</span>
                        </div>
                        <div class="pb-ins-stock__bar" aria-hidden="true">
                            @foreach ($avail->segments as $segment)
                                <span @class(['is-in' => $segment['available']]) style="width: {{ round($segment['days'] / $segTotal * 100, 2) }}%"></span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>

            {{-- Best month --}}
            @php $season = $insights->seasonality; $monthsLbl = ['','J','F','M','A','M','J','J','A','S','O','N','D']; $maxMonth = max(0.01, collect($season->monthlyAverages)->filter()->max() ?? 0.01); @endphp
            <section class="pb-panel pb-ins-card">
                <h3 class="pb-ins-card__title">{{ __('Best month to buy') }}</h3>
                @if ($season->hasEnoughData)
                    <div class="pb-ins-bars" aria-hidden="true">
                        @for ($m = 1; $m <= 12; $m++)
                            <div @class(['pb-ins-bars__bar', 'is-current' => in_array($m, $season->cheapestMonths)])
                                 style="height: {{ $season->monthlyAverages[$m] ? max(6, (int) round($season->monthlyAverages[$m] / $maxMonth * 100)) : 2 }}%"></div>
                        @endfor
                    </div>
                    <div class="pb-ins-months" aria-hidden="true">
                        @for ($m = 1; $m <= 12; $m++)<span>{{ $monthsLbl[$m] }}</span>@endfor
                    </div>
                    <p class="sr-only">
                        {{ __('Cheapest months: :months.', ['months' => collect($season->cheapestMonths)->map(fn (int $m): string => \Illuminate\Support\Carbon::create(null, $m, 1)->translatedFormat('F'))->join(', ')]) }}
                    </p>
                    <ul class="sr-only">
                        @for ($m = 1; $m <= 12; $m++)
                            @if ($season->monthlyAverages[$m])
                                <li>{{ __(':month: average :price', ['month' => \Illuminate\Support\Carbon::create(null, $m, 1)->translatedFormat('F'), 'price' => $money((float) $season->monthlyAverages[$m])]) }}</li>
                            @endif
                        @endfor
                    </ul>
                @else
                    <div class="pb-ins-card__waiting">
                        <x-filament::icon icon="heroicon-o-calendar" class="h-6 w-6" />
                        <p>{{ __('Seasonal patterns need about 12 months of prices.') }}</p>
                    </div>
                @endif
            </section>

        </div>
    @endif
</div>
