<section class="pb-panel" aria-labelledby="pb-alerts" wire:key="section-alerts">
    <div class="pb-dash-panel__head">
        <div>
            <p class="pb-dash-panel__eyebrow pb-dash-panel__eyebrow--alert">
                <x-filament::icon icon="heroicon-o-bell" class="h-4 w-4" />{{ __('Your alerts') }}
            </p>
            <h2 id="pb-alerts" class="pb-dash-panel__title pb-dash-panel__title--sm">
                @if ($count > 0)
                    {{ trans_choice(':count alert this week|:count alerts this week', $count, ['count' => $count]) }}
                @else
                    {{ __('No alerts this week') }}
                @endif
            </h2>
        </div>
    </div>
    @foreach ($rows as $index => $row)
        <a @if ($row['url']) href="{{ $row['url'] }}" @endif class="pb-dash-row" wire:key="alert-{{ $index }}">
            <span class="pb-dash-row__text">
                <span class="pb-dash-row__title">{{ $row['title'] }}</span>
                <span class="pb-dash-row__detail">{{ $row['detail'] }}</span>
            </span>
            <span class="pb-dash-row__when">{{ $row['when'] }}</span>
        </a>
    @endforeach
</section>
