@php
    $card = \App\Dto\ProductCardDto::for($getRecord());
@endphp
<div class="pb-list-cell">
    @if ($card->verdict)
        <x-verdict-pill :card="$card" />
    @else
        <span class="pb-list-muted">—</span>
    @endif
</div>
