{{-- The placeholder of a lazy widget (HasLoadingMessage). It keeps the grid column of Filament's loading section. --}}
@php
    $columnSpan = is_array($columnSpan ?? null) ? $columnSpan : ['default' => $columnSpan ?? null];
    $columnStart = is_array($columnStart ?? null) ? $columnStart : ['default' => $columnStart ?? null];
    $height ??= '8rem';
@endphp

<x-filament::grid.column
    :default="$columnSpan['default'] ?? 1"
    :sm="$columnSpan['sm'] ?? null"
    :md="$columnSpan['md'] ?? null"
    :lg="$columnSpan['lg'] ?? null"
    :xl="$columnSpan['xl'] ?? null"
    :twoXl="$columnSpan['2xl'] ?? null"
    :defaultStart="$columnStart['default'] ?? null"
    :smStart="$columnStart['sm'] ?? null"
    :mdStart="$columnStart['md'] ?? null"
    :lgStart="$columnStart['lg'] ?? null"
    :xlStart="$columnStart['xl'] ?? null"
    :twoXlStart="$columnStart['2xl'] ?? null"
    class="fi-loading-section"
>
    <x-filament::section style="min-height: {{ $height }}">
        <div class="pb-widget-loading" role="status">
            <span class="pb-loader" aria-hidden="true"></span>
            <span class="pb-widget-loading__text">{{ $message }}</span>
        </div>
    </x-filament::section>
</x-filament::grid.column>
