@props(['product', 'size' => 'md', 'link' => true])
{{--
    The one product thumbnail: a white, rounded well with the image contained
    inside it. The white shows through transparent images. It links to the
    product, except where the thumbnail already sits inside a link or on the
    product page. The title next to it is the link that keyboard and screen
    reader users get, so this link stays out of the tab order.
--}}
@php
    /** @var \App\Models\Product $product */
    $classes = ['pb-thumb', 'pb-thumb--'.$size];
@endphp
@if ($link)
    <a
        href="{{ $product->view_url }}"
        tabindex="-1"
        aria-hidden="true"
        {{ $attributes->class($classes) }}
    >
@else
    <span {{ $attributes->class($classes) }}>
@endif
    <img
        src="{{ $product->primary_image }}"
        alt=""
        loading="lazy"
        onerror="this.onerror=null;this.src='/images/placeholder.png';"
    >
@if ($link)
    </a>
@else
    </span>
@endif
