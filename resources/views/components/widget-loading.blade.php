{{-- The placeholder of a lazy widget (HasLoadingMessage). It keeps the grid column of Filament's loading section. --}}
@php
    $height ??= '8rem';
@endphp

<div
    {{
        (new \Filament\Support\View\ComponentAttributeBag)
            ->gridColumn($columnSpan ?? [], $columnStart ?? [])
            ->class(['fi-loading-section'])
    }}
>
    {{-- `fi-loading-section` centres its items, so the section must fill the column. --}}
    <x-filament::section class="w-full" style="min-height: {{ $height }}">
        <div class="pb-widget-loading" role="status">
            <span class="pb-loader" aria-hidden="true"></span>
            <span class="pb-widget-loading__text">{{ $message }}</span>
        </div>
    </x-filament::section>
</div>
