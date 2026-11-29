@php
    $card = \App\Dto\ProductCardDto::for($getRecord());
@endphp
<div class="pb-list-cell">
    @if ($card->sparkline)
        <svg viewBox="0 0 100 28" width="120" height="32" aria-hidden="true" class="pb-spark pb-spark--{{ $card->priceTone }}">
            <path d="{{ $card->sparkline }}" />
        </svg>
    @else
        <span class="pb-list-muted">—</span>
    @endif
</div>
