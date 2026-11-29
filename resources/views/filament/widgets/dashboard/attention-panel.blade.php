<section class="pb-panel" aria-labelledby="pb-attention" wire:key="section-needs_attention">
    <div class="pb-dash-panel__head">
        <div>
            <p class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--health">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-4 w-4" />{{ __('Needs attention') }}
            </p>
            <h2 id="pb-attention" class="pb-dash-panel__title pb-dash-panel__title--sm">
                @if ($count > 0)
                    {{ trans_choice(':count listing failed its last check|:count listings failed their last check', $count, ['count' => $count]) }}
                @else
                    {{ __('Every listing checked fine') }}
                @endif
            </h2>
        </div>
    </div>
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
</section>
