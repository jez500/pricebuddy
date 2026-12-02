<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

class SchemaOrgService
{
    /**
     * Schema.org identifier properties an Offer (or variant Product) may carry, matched
     * against values in the page URL's query string.
     */
    private const array IDENTIFIER_KEYS = ['sku', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14', 'mpn', 'productID'];

    /**
     * Shortest URL query value that may be matched against a product code, so values such
     * as `?page=1` cannot select an offer.
     */
    private const int MIN_IDENTIFIER_LENGTH = 3;

    /**
     * Parse product data from schema.org JSON-LD.
     *
     * Assumes $collection is a collection of schema.org JSON-LD. The one we need has
     *
     * @type = Product or ProductGroup. From there, extract out data for the field we want.
     *
     * When $url is given and the product lists several offers (or a ProductGroup lists
     * several variants), the price and availability come from the one that $url selects.
     * See matchOfferForUrl() for the rules; without a single match the first offer is used.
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

            return in_array('product', $types, true) || in_array('productgroup', $types, true);
        });

        if (! is_array($schema)) {
            return null;
        }

        $schema = self::resolveOffers($schema, $url);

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
     * Narrow the node's offers to the one the URL selects. For a ProductGroup (or any node
     * with hasVariant) each variant becomes a candidate offer, carrying the variant's url and
     * identifiers, and the first variant stands in when nothing matches. Missing name, image
     * and description are taken from that variant too.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function resolveOffers(array $schema, ?string $url): array
    {
        $variantOffers = self::variantOffers(data_get($schema, 'hasVariant'));

        $candidates = $variantOffers !== []
            ? $variantOffers
            : data_get($schema, 'offers');

        if ($offer = self::matchOfferForUrl($candidates, $url)) {
            $schema['offers'] = $offer;
        } elseif ($variantOffers !== [] && empty($schema['offers'])) {
            $schema['offers'] = $variantOffers[0];
        }

        if ($variantOffers !== []) {
            $firstVariant = data_get($schema, 'hasVariant.0');

            foreach (['name', 'image', 'description'] as $key) {
                if (empty($schema[$key]) && is_array($firstVariant) && ! empty($firstVariant[$key])) {
                    $schema[$key] = $firstVariant[$key];
                }
            }
        }

        return $schema;
    }

    /**
     * Turn a hasVariant list into one candidate offer per variant: the variant's own offer
     * (or its first offer), with the variant's url and identifiers filled in where the
     * offer lacks them. Variants without an offer are skipped.
     *
     * @return list<array<string, mixed>>
     */
    private static function variantOffers(mixed $variants): array
    {
        if (! is_array($variants) || ! array_is_list($variants)) {
            return [];
        }

        $offers = [];

        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $offer = data_get($variant, 'offers');

            if (is_array($offer) && array_is_list($offer)) {
                $offer = $offer[0] ?? null;
            }

            if (! is_array($offer)) {
                continue;
            }

            $inherited = array_intersect_key($variant, array_flip([...self::IDENTIFIER_KEYS, 'url']));

            $offers[] = array_filter($offer, static fn ($value): bool => $value !== null && $value !== '') + $inherited;
        }

        return $offers;
    }

    /**
     * Find the single offer the page URL selects, trying in order:
     *
     * 1. Offer url: every query parameter on the offer's url appears in the page URL with
     *    the same value (case-insensitive). Offer urls without a query are ignored, so a
     *    store that links every variant to the same page cannot match them all.
     * 2. Product code: a query value in the page URL equals the offer's sku, gtin, mpn or
     *    productID (case-insensitive).
     *
     * A rule only counts when exactly one offer matches. Returns null when there are fewer
     * than two offers, no URL, or no unambiguous match.
     *
     * @return array<string, mixed>|null
     */
    private static function matchOfferForUrl(mixed $offers, ?string $url): ?array
    {
        if (blank($url) || ! is_array($offers) || ! array_is_list($offers) || count($offers) < 2) {
            return null;
        }

        $offers = array_values(array_filter($offers, 'is_array'));
        $pageQuery = self::queryParameters($url);

        if ($pageQuery === []) {
            return null;
        }

        $byUrl = array_filter($offers, static function (array $offer) use ($pageQuery): bool {
            $offerUrl = data_get($offer, 'url');
            $offerQuery = is_string($offerUrl) ? self::queryParameters($offerUrl) : [];

            return $offerQuery !== [] && array_intersect_assoc($offerQuery, $pageQuery) === $offerQuery;
        });

        if (count($byUrl) === 1) {
            return reset($byUrl);
        }

        $pageValues = array_filter(
            $pageQuery,
            static fn (string $value): bool => mb_strlen($value) >= self::MIN_IDENTIFIER_LENGTH,
        );

        $byIdentifier = array_filter($offers, static function (array $offer) use ($pageValues): bool {
            foreach (self::IDENTIFIER_KEYS as $key) {
                $identifier = data_get($offer, $key);

                if (is_scalar($identifier) && in_array(mb_strtolower((string) $identifier), $pageValues, true)) {
                    return true;
                }
            }

            return false;
        });

        return count($byIdentifier) === 1 ? reset($byIdentifier) : null;
    }

    /**
     * A URL's query parameters as a lowercased name => value map, keeping only scalar,
     * non-empty values (array parameters such as `a[]=` are dropped).
     *
     * @return array<string, string>
     */
    private static function queryParameters(string $url): array
    {
        parse_str((string) parse_url(html_entity_decode($url), PHP_URL_QUERY), $query);

        $parameters = [];

        foreach ($query as $name => $value) {
            if (is_string($value) && trim($value) !== '') {
                $parameters[mb_strtolower((string) $name)] = mb_strtolower(trim($value));
            }
        }

        return $parameters;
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
