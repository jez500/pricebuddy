{{--
    Price and stock alerts sent this week. The bell counts every notification,
    so the panel names the kind it counts. With no rows it is plain text, not a
    toggle that opens nothing.
--}}
<section class="pb-panel" aria-labelledby="pb-alerts" wire:key="section-alerts">
    @php
        $heading = $count > 0
            ? __(':count this week', ['count' => $count])
            : __('None this week');
    @endphp
    @if ($rows !== [])
        <button
            type="button"
            class="pb-dash-panel__head pb-dash-panel__toggle"
            wire:click="togglePanel('alerts')"
            aria-expanded="{{ $expanded ? 'true' : 'false' }}"
            aria-controls="pb-alerts-rows"
        >
            <span>
                <span class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--alert">
                    <x-filament::icon icon="heroicon-o-bell" class="h-4 w-4" />{{ __('Price and stock alerts') }}
                </span>
                <span id="pb-alerts" class="pb-dash-panel__title pb-dash-panel__title--sm">{{ $heading }}</span>
            </span>
            <x-filament::icon icon="heroicon-m-chevron-down" @class(['pb-dash-panel__chevron h-5 w-5', 'is-open' => $expanded]) />
        </button>
    @else
        <div class="pb-dash-panel__head">
            <span>
                <span class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--alert">
                    <x-filament::icon icon="heroicon-o-bell" class="h-4 w-4" />{{ __('Price and stock alerts') }}
                </span>
                <span id="pb-alerts" class="pb-dash-panel__title pb-dash-panel__title--sm">{{ $heading }}</span>
            </span>
        </div>
    @endif
    @if ($expanded && $rows !== [])
        <div id="pb-alerts-rows">
            @foreach ($rows as $index => $row)
                <a @if ($row['url']) href="{{ $row['url'] }}" @endif class="pb-dash-row" wire:key="alert-{{ $index }}">
                    <span class="pb-dash-row__text">
                        <span class="pb-dash-row__title">{{ $row['title'] }}</span>
                        <span class="pb-dash-row__detail">{{ $row['detail'] }}</span>
                    </span>
                    <span class="pb-dash-row__when">{{ $row['when'] }}</span>
                </a>
            @endforeach
        </div>
    @endif
</section>
