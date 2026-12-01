@props(['url' => null])
{{-- Marks a price that the meter leaves out as unusual. Only the icon shows. Hover,
     focus or a tap shows the text. With a URL, the icon links to the unusual prices
     in the price history. --}}
@if ($url)
    <a href="{{ $url }}" class="pb-tile__flag" x-data="{}" x-tooltip="{ content: @js(__('Unusual reading, left out')), theme: $store.theme }" aria-label="{{ __('Unusual reading, left out') }}"><x-filament::icon icon="heroicon-m-exclamation-triangle" /></a>
@else
    <span class="pb-tile__flag" tabindex="0" x-data="{}" x-tooltip="{ content: @js(__('Unusual reading, left out')), theme: $store.theme }" role="img" aria-label="{{ __('Unusual reading, left out') }}"><x-filament::icon icon="heroicon-m-exclamation-triangle" /></span>
@endif
