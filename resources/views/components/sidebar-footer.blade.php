@php
    $failedListingCount = (int) ($failedListingCount ?? 0);
@endphp
<div class="pb-health-wrap" x-show="$store.sidebar.isOpen">
    <div @class(['pb-health', 'pb-health--warn' => $failedListingCount > 0])>
        @if ($failedListingCount > 0)
            <div class="pb-health__title">
                <span class="pb-health__dot" aria-hidden="true"></span>
                {{ trans_choice(':count listing failed its last check|:count listings failed their last check', $failedListingCount, ['count' => $failedListingCount]) }}
            </div>
            <a href="{{ $reviewUrl }}" class="pb-btn-neutral">{{ __('Review and fix') }}</a>
        @else
            <div class="pb-health__title pb-health__title--ok">
                <span class="pb-health__dot" aria-hidden="true"></span>
                {{ __('All listings checked') }}
            </div>
        @endif
        <div class="pb-health__divider"></div>
        <a href="{{ $statusUrl }}" class="pb-health__meta">{{ __('System status') }} · {{ $content }}</a>
    </div>
</div>
