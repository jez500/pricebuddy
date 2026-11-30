<section class="pb-panel" aria-labelledby="pb-attention" wire:key="section-needs_attention">
    <button
        type="button"
        class="pb-dash-panel__head pb-dash-panel__toggle"
        wire:click="togglePanel('needs_attention')"
        aria-expanded="{{ $expanded ? 'true' : 'false' }}"
        aria-controls="pb-attention-rows"
    >
        <span>
            <span class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--health">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-4 w-4" />{{ __('Needs attention') }}
            </span>
            <span id="pb-attention" class="pb-dash-panel__title pb-dash-panel__title--sm">
                @if ($count > 0)
                    {{ trans_choice(':count listing failed its last check|:count listings failed their last check', $count, ['count' => $count]) }}
                @else
                    {{ __('Every listing checked fine') }}
                @endif
            </span>
        </span>
        @if ($rows !== [])
            <x-filament::icon icon="heroicon-m-chevron-down" @class(['pb-dash-panel__chevron h-5 w-5', 'is-open' => $expanded]) />
        @endif
    </button>
    @if ($expanded)
        <div id="pb-attention-rows">
            @foreach ($rows as $index => $row)
                <a href="{{ $row['url'] }}" class="pb-dash-row" wire:key="attention-{{ $index }}">
                    <span class="pb-dash-row__dot" aria-hidden="true"></span>
                    <span class="pb-dash-row__text">
                        <span class="pb-dash-row__title">{{ $row['title'] }}</span>
                        <span class="pb-dash-row__detail">{{ $row['store'] }} · {{ $row['detail'] }}</span>
                    </span>
                    <span class="pb-btn-neutral">{{ __('Fix') }}</span>
                </a>
            @endforeach
        </div>
    @endif
</section>
