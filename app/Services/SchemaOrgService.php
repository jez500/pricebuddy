<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

class SchemaOrgService
{
    /**
     * Parse product data from schema.org JSON-LD.
     *
     * Assumes $collection is a collection of schema.org JSON-LD. The one we need has
     *
     * @type = Product. From there, extract out data for the field we want.
     *
     * When $url is given and the product lists one Offer per variant, the price and
     * availability come from the Offer whose url matches it (e.g. Shopify's ?variant=).
     */
    public static function parseSchemaOrg(Collection $collection, string $field, ?string $url = null): ?string
    {
        // Match the Product node case-insensitively, and tolerate an array @type
        // (e.g. ["Product", "Thing"]). Some sites use a lowercase "product" type.
        $schema = $collection->first(function ($item): bool {
            $types = array_map(
                static fn ($type): string => strtolower((string) $type),
                (array) data_get($item, '@type'),
            );

            return in_array('product', $types, true);
        });

        if (! $schema) {
            return null;
        }

        if ($offer = self::matchOfferForUrl(data_get($schema, 'offers'), $url)) {
            data_set($schema, 'offers', $offer);
        }

        $value = match ($field) {
            // Get title from name.
            'title' => data_get($schema, 'name'),
            // Full description.
            'description' => data_get($schema, 'description'),
            // First try for lowest, then price, finally priceSpecification price.
            'price' => data_get($schema, 'offers.lowPrice', data_get($schema, 'offers.price', data_get($schema, 'offers.0.price', data_get($schema, 'offers.priceSpecification.price')))),
            // Currency.
            'price_currency' => data_get($schema, 'offers.priceCurrency', data_get($schema, 'offers.0.priceCurrency', data_get($schema, 'offers.priceSpecification.priceCurrency', 'USD'))),
            // Image: a string, an array of strings, an ImageObject ({url: ...}), or an array of those.
            'image' => self::firstImageString(data_get($schema, 'image')),
            // Availability should be a string, sometimes array of strings.
            'availability' => is_string(data_get($schema, 'offers.availability', data_get($schema, 'offers.0.availability')))
                ? data_get($schema, 'offers.availability', data_get($schema, 'offers.0.availability'))
                : (is_string(data_get($schema, 'offers.availability.0', data_get($schema, 'offers.0.availability.0')))
                    ? data_get($schema, 'offers.availability.0', data_get($schema, 'offers.0.availability.0'))
                    : null),
            default => null
        };

        // Schema.org fields are occasionally nested arrays/objects; coerce scalars to
        // string and anything non-stringable to null so the ?string contract always holds.
        if (is_array($value)) {
            return null;
        }

        return $value === null ? null : (string) $value;
    }

    /**
     * Find the Offer in a list of offers that corresponds to the given page URL. Matches on
     * the `variant` query parameter (Shopify and similar). Returns null when there is no list of offers, no URL, or no unambiguous match.
     *
     * @return array<string, mixed>|null
     */
    private static function matchOfferForUrl(mixed $offers, ?string $url): ?array
    {
        if (blank($url) || ! is_array($offers) || ! array_is_list($offers) || count($offers) < 2) {
            return null;
        }

        $target = self::offerUrlKey($url);

        if ($target === null) {
            return null;
        }

        foreach ($offers as $offer) {
            $offerUrl = data_get($offer, 'url');

            if (is_array($offer) && is_string($offerUrl) && self::offerUrlKey($offerUrl) === $target) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * Reduce a URL to the part that identifies a variant: its `variant` query parameter when
     * present, otherwise null (a bare product URL does not single out an offer).
     */
    private static function offerUrlKey(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $variant = $query['variant'] ?? null;

        return is_string($variant) && $variant !== '' ? 'variant:'.$variant : null;
    }

    /**
     * Resolve the first usable image URL string from a schema.org image value, which may be
     * a string, an array of strings, an ImageObject (`{"url": ...}`), or an array of those.
     */
    private static function firstImageString(mixed $image): ?string
    {
        if (is_string($image)) {
            return $image;
        }

        if (! is_array($image)) {
            return null;
        }

        // Single ImageObject: {"@type": "ImageObject", "url": "..."}.
        if (is_string($url = data_get($image, 'url'))) {
            return $url;
        }

        foreach ($image as $item) {
            if (is_string($item)) {
                return $item;
            }

            if (is_array($item) && is_string($url = data_get($item, 'url'))) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Extract a product field from HTML microdata (itemscope/itemprop) as a fallback to
     * JSON-LD. Anchored to a schema.org/Product itemscope. Returns null when the HTML is
     * blank, has no Product microdata, lacks the field, or any Crawler error occurs.
     */
    public static function parseMicrodata(?string $html, string $field): ?string
    {
        if (blank($html)) {
            return null;
        }

        $itemprop = match ($field) {
            'title' => 'name',
            'description' => 'description',
            'price' => 'price',
            'price_currency' => 'priceCurrency',
            'image' => 'image',
            'availability' => 'availability',
            default => null,
        };

        if ($itemprop === null) {
            return null;
        }

        try {
            $product = (new Crawler($html))
                ->filter('[itemscope][itemtype*="schema.org/Product"]')
                ->first();

            if (! $product->count()) {
                return null;
            }

            $node = $product->filter('[itemprop="'.$itemprop.'"]')->first();

            return $node->count() ? self::microdataValue($node) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Resolve a microdata property node's value: the `content` attribute, else a media
     * element's `src`, else a link element's `href`, else the trimmed text content.
     */
    private static function microdataValue(Crawler $node): ?string
    {
        $content = $node->attr('content');
        if ($content !== null && trim($content) !== '') {
            return trim($content);
        }

        $tag = strtolower($node->nodeName());

        if ($tag === 'data' && filled($value = $node->attr('value'))) {
            return trim($value);
        }

        if (in_array($tag, ['img', 'source', 'iframe', 'embed', 'video', 'audio', 'track'], true)
            && filled($src = $node->attr('src'))) {
            return trim($src);
        }

        if (in_array($tag, ['a', 'link', 'area'], true) && filled($href = $node->attr('href'))) {
            return trim($href);
        }

        return filled($text = trim($node->text(''))) ? $text : null;
    }
}
