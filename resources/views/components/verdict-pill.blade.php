@props(['card'])
{{--
    The one verdict pill. It shows the short label, such as "Great price", in the
    verdict tone. A low-confidence verdict shows "Too early" in the neutral tone,
    and its tooltip says why. Otherwise the full verdict sentence goes in the
    tooltip, and in screen-reader text when it says more than the label.
--}}
@if ($card->verdict)
    @php
        $tooEarly = $card->verdictTone === 'unknown';
        $sentence = $tooEarly ? __('Not enough price history for a verdict yet') : __($card->verdict);
        $extra = $sentence !== $card->verdictLabel ? '<span class="sr-only">: '.e($sentence).'</span>' : '';
    @endphp
    <span
        {{ $attributes->class(['pb-pill', 'pb-pill--'.$card->verdictTone]) }}
        data-verdict-tone="{{ $card->verdictTone }}"
        title="{{ $sentence }}"
    >{{ $card->verdictLabel }}{!! $extra !!}</span>
@endif
