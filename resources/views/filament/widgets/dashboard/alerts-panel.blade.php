<section class="pb-panel" aria-labelledby="pb-alerts" wire:key="section-alerts">
    <button
        type="button"
        class="pb-dash-panel__head pb-dash-panel__toggle"
        wire:click="togglePanel('alerts')"
        aria-expanded="{{ $expanded ? 'true' : 'false' }}"
        aria-controls="pb-alerts-rows"
    >
        <span>
            <span class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--alert">
                <x-filament::icon icon="heroicon-o-bell" class="h-4 w-4" />{{ __('Your alerts') }}
            </span>
            <span id="pb-alerts" class="pb-dash-panel__title pb-dash-panel__title--sm">
                @if ($count > 0)
                    {{ trans_choice(':count alert this week|:count alerts this week', $count, ['count' => $count]) }}
                @else
                    {{ __('No alerts this week') }}
                @endif
            </span>
        </span>
        @if ($rows !== [])
            <x-filament::icon icon="heroicon-m-chevron-down" @class(['pb-dash-panel__chevron h-5 w-5', 'is-open' => $expanded]) />
        @endif
    </button>
    @if ($expanded)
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
