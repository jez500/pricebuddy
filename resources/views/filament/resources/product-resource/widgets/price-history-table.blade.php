@php
    $suspectCount = count($this->suspectPriceIds());
@endphp

<x-filament-widgets::widget>
    <div class="pb-history">
        <div class="pb-history__head">
            <div>
                <h2 class="pb-panel__title">{{ __('Every recorded price') }}</h2>
                <p class="pb-panel__sub">{{ __('Filters apply as you change them.') }} {{ __('Deleting a price record updates the chart and statistics. The tracked URL is kept.') }}</p>
            </div>
            <x-filament::button color="gray" size="sm" class="pb-btn-neutral" wire:click="clearFilters" wire:loading.attr="disabled">
                {{ __('Reset filters') }}
            </x-filament::button>
        </div>

        @if ($suspectCount > 0)
            <div class="pb-history__suspect" role="status">
                <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5 flex-none" />
                <div class="pb-history__suspect-text">
                    <strong>{{ trans_choice(':count reading of zero or less|:count readings of zero or less', $suspectCount, ['count' => $suspectCount]) }}</strong>
                    <span>{{ __('A failed price check usually causes these. They pull the low price down.') }}</span>
                </div>
                <x-filament::button color="gray" size="sm" class="pb-btn-neutral" wire:click="showSuspectPrices">
                    {{ __('Show them') }}
                </x-filament::button>
            </div>
        @endif

        <div class="pb-panel pb-history__filters">
            {{ $this->filtersForm }}
        </div>

        <div class="pb-history__table">
            {{ $this->table }}
        </div>
    </div>
</x-filament-widgets::widget>
