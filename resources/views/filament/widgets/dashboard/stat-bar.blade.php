{{-- Potential savings is null when the products use different currencies. The amounts cannot be added. --}}
<div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
    @php
        $cells = [
            ['label' => __('Tracked'), 'value' => $stats['tracked']],
            ['label' => __('At 12-month low'), 'value' => $stats['atLowest']],
            ['label' => __('Below average'), 'value' => $stats['belowAverage']],
            ['label' => __('Out of stock'), 'value' => $stats['outOfStock']],
            ['label' => __('Potential savings'), 'value' => $stats['potentialSavings'] ?? '—', 'title' => $stats['potentialSavings'] === null ? __('Not shown: your products use more than one currency.') : null],
        ];
    @endphp
    @foreach ($cells as $cell)
        <div class="fi-wi-stats-overview-stat rounded-xl bg-white dark:bg-gray-900 ring-1 ring-gray-950/5 dark:ring-white/10 p-4" @if ($cell['title'] ?? null) title="{{ $cell['title'] }}" @endif>
            <div class="text-sm text-gray-500 dark:text-gray-400">{{ $cell['label'] }}</div>
            <div class="text-2xl font-bold text-gray-950 dark:text-white">{{ $cell['value'] }}</div>
        </div>
    @endforeach
</div>
