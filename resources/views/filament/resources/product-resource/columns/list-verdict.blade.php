@php
    $card = \App\Dto\ProductCardDto::for($getRecord());
@endphp
<div class="pb-list-cell">
    @if ($card->verdict)
        <span class="pb-pill pb-pill--{{ $card->verdictTone }}">{{ $card->verdict }}</span>
    @else
        <span class="pb-list-muted">—</span>
    @endif
</div>
