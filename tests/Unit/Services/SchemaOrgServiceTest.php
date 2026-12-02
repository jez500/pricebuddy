<?php

namespace Tests\Unit\Services;

use App\Services\SchemaOrgService;
use Tests\TestCase;

class SchemaOrgServiceTest extends TestCase
{
    public function test_parse_schema_org_extracts_correct_data()
    {
        $jsonLd = [
            [
                '@type' => 'Product',
                'name' => 'Test Product',
                'description' => 'Test Description',
                'image' => 'https://example.com/image.jpg',
                'offers' => [
                    'price' => '19.99',
                    'priceCurrency' => 'USD',
                ],
            ],
        ];

        $collection = collect($jsonLd);

        $this->assertEquals('Test Product', SchemaOrgService::parseSchemaOrg($collection, 'title'));
        $this->assertEquals('Test Description', SchemaOrgService::parseSchemaOrg($collection, 'description'));
        $this->assertEquals('19.99', SchemaOrgService::parseSchemaOrg($collection, 'price'));
        $this->assertEquals('USD', SchemaOrgService::parseSchemaOrg($collection, 'price_currency'));
        $this->assertEquals('https://example.com/image.jpg', SchemaOrgService::parseSchemaOrg($collection, 'image'));
    }

    public function test_parse_schema_org_image_handles_array_of_image_objects(): void
    {
        $jsonLd = [[
            '@type' => 'Product',
            'image' => [
                ['@type' => 'ImageObject', 'url' => 'https://example.com/a.jpg'],
                ['@type' => 'ImageObject', 'url' => 'https://example.com/b.jpg'],
            ],
        ]];

        $this->assertSame('https://example.com/a.jpg', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'image'));
    }

    public function test_parse_schema_org_image_handles_single_image_object(): void
    {
        $jsonLd = [[
            '@type' => 'Product',
            'image' => ['@type' => 'ImageObject', 'url' => 'https://example.com/a.jpg'],
        ]];

        $this->assertSame('https://example.com/a.jpg', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'image'));
    }

    public function test_parse_schema_org_image_returns_null_for_unstringable_structure(): void
    {
        $jsonLd = [[
            '@type' => 'Product',
            'image' => [['nested' => ['deeper' => 'array']]],
        ]];

        $this->assertNull(SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'image'));
    }

    public function test_parse_schema_org_never_returns_an_array_for_a_nested_value(): void
    {
        // A name expressed as an unexpected array must not break the ?string contract.
        $jsonLd = [[
            '@type' => 'Product',
            'name' => ['unexpected' => 'array'],
        ]];

        $this->assertNull(SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'title'));
    }

    public function test_parse_schema_org_handles_different_price_formats()
    {
        // lowPrice
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    'lowPrice' => '15.00',
                ],
            ],
        ];
        $this->assertEquals('15.00', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'price'));

        // priceSpecification
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    'priceSpecification' => [
                        'price' => '25.00',
                    ],
                ],
            ],
        ];
        $this->assertEquals('25.00', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'price'));
    }

    public function test_parse_schema_org_handles_image_array()
    {
        $jsonLd = [
            [
                '@type' => 'Product',
                'image' => [
                    'https://example.com/image1.jpg',
                    'https://example.com/image2.jpg',
                ],
            ],
        ];
        $this->assertEquals('https://example.com/image1.jpg', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'image'));
    }

    public function test_parse_schema_org_returns_null_if_no_product_found()
    {
        $jsonLd = [
            [
                '@type' => 'NewsArticle',
                'name' => 'Not a product',
            ],
        ];
        $this->assertNull(SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'title'));
    }

    public function test_parse_schema_org_matches_product_type_case_insensitively()
    {
        // Some sites (e.g. danmurphys.com.au) use a lowercase "product" @type.
        $jsonLd = [
            [
                '@context' => 'https://www.schema.org',
                '@type' => 'product',
                'name' => 'Lowercase Widget',
                'image' => 'https://example.com/w.png',
                'offers' => [
                    '@type' => 'Offer',
                    'price' => '48.95',
                    'priceCurrency' => 'AUD',
                    'availability' => 'http://schema.org/InStock',
                ],
            ],
        ];

        $this->assertEquals('Lowercase Widget', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'title'));
        $this->assertEquals('48.95', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'price'));
        $this->assertEquals('https://example.com/w.png', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'image'));
        $this->assertEquals('http://schema.org/InStock', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'availability'));
    }

    public function test_parse_schema_org_matches_array_type_containing_product()
    {
        $jsonLd = [
            [
                '@type' => ['Product', 'Thing'],
                'name' => 'Array Type Widget',
                'offers' => ['@type' => 'Offer', 'price' => '5.00'],
            ],
        ];

        $this->assertEquals('Array Type Widget', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'title'));
    }

    private function microdataHtml(): string
    {
        return <<<'HTML'
<div itemscope itemtype="https://schema.org/Product">
  <h1 itemprop="name">Premium Leather Boots</h1>
  <img itemprop="image" src="https://example.com/boots.jpg" alt="Boots" />
  <p itemprop="description">Durable and stylish waterproof boots.</p>
  <div itemprop="offers" itemscope itemtype="https://schema.org/Offer">
    <span itemprop="priceCurrency" content="USD">$</span>
    <span itemprop="price" content="149.99">149.99</span>
    <link itemprop="availability" href="https://schema.org/InStock" />In Stock
  </div>
</div>
HTML;
    }

    public function test_parse_microdata_extracts_all_fields(): void
    {
        $html = $this->microdataHtml();

        $this->assertSame('Premium Leather Boots', SchemaOrgService::parseMicrodata($html, 'title'));
        $this->assertSame('Durable and stylish waterproof boots.', SchemaOrgService::parseMicrodata($html, 'description'));
        $this->assertSame('149.99', SchemaOrgService::parseMicrodata($html, 'price'));
        // content="USD" wins over the visible "$" text.
        $this->assertSame('USD', SchemaOrgService::parseMicrodata($html, 'price_currency'));
        // <img> -> src.
        $this->assertSame('https://example.com/boots.jpg', SchemaOrgService::parseMicrodata($html, 'image'));
        // <link> -> href (a full schema.org URL StockStatus can map).
        $this->assertSame('https://schema.org/InStock', SchemaOrgService::parseMicrodata($html, 'availability'));
    }

    public function test_parse_microdata_returns_null_without_product_itemscope(): void
    {
        $html = '<div itemscope itemtype="https://schema.org/Article"><span itemprop="name">Not a product</span></div>';

        $this->assertNull(SchemaOrgService::parseMicrodata($html, 'title'));
    }

    public function test_parse_microdata_returns_null_when_field_missing(): void
    {
        $html = '<div itemscope itemtype="https://schema.org/Product"><span itemprop="name">Widget</span></div>';

        $this->assertSame('Widget', SchemaOrgService::parseMicrodata($html, 'title'));
        $this->assertNull(SchemaOrgService::parseMicrodata($html, 'price'));
    }

    public function test_parse_microdata_returns_null_for_blank_html_or_unknown_field(): void
    {
        $this->assertNull(SchemaOrgService::parseMicrodata(null, 'title'));
        $this->assertNull(SchemaOrgService::parseMicrodata('', 'title'));
        $this->assertNull(SchemaOrgService::parseMicrodata(
            '<div itemscope itemtype="https://schema.org/Product"><span itemprop="name">X</span></div>',
            'unknown_field',
        ));
    }

    public function test_parse_microdata_reads_the_data_element_value_attribute(): void
    {
        $html = '<div itemscope itemtype="https://schema.org/Product">'
            .'<span itemprop="name">Widget</span>'
            .'<div itemprop="offers" itemscope itemtype="https://schema.org/Offer">'
            .'<data itemprop="price" value="9.99">£9.99</data>'
            .'</div></div>';

        $this->assertSame('9.99', SchemaOrgService::parseMicrodata($html, 'price'));
    }

    public function test_parse_microdata_does_not_throw_on_malformed_html(): void
    {
        $html = '<div itemscope itemtype="https://schema.org/Product"><span itemprop="name">Broken';

        // Must not throw; the libxml parser usually recovers the value, but null is also acceptable.
        $value = SchemaOrgService::parseMicrodata($html, 'title');

        $this->assertTrue($value === null || $value === 'Broken');
    }

    public function test_parse_schema_org_handles_availability_formats()
    {
        // Simple string availability
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    'availability' => 'https://schema.org/InStock',
                ],
            ],
        ];
        $this->assertEquals('https://schema.org/InStock', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'availability'));

        // Array availability
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    '0' => [
                        'availability' => 'https://schema.org/OutOfStock',
                    ],
                ],
            ],
        ];
        $this->assertEquals('https://schema.org/OutOfStock', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'availability'));

        // Array of strings availability
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    'availability' => ['https://schema.org/InStock', 'something else'],
                ],
            ],
        ];
        $this->assertEquals('https://schema.org/InStock', SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'availability'));

        // Non-string availability (e.g., an object/array that is not normalized)
        $jsonLd = [
            [
                '@type' => 'Product',
                'offers' => [
                    'availability' => ['type' => 'ItemAvailability', 'value' => 'InStock'],
                ],
            ],
        ];
        // Currently it would return the array if we just use data_get directly.
        // We want it to return null if it's not a string or first element is not a string.
        $this->assertNull(SchemaOrgService::parseSchemaOrg(collect($jsonLd), 'availability'));
    }

    /**
     * Shopify-style product with one Offer per variant, each linking to its own ?variant= URL.
     */
    private function multiVariantJsonLd(): array
    {
        return [
            [
                '@type' => 'Product',
                'name' => 'Frame Kit',
                'offers' => [
                    [
                        '@type' => 'Offer',
                        'name' => 'Blue / 300mm',
                        'price' => 250,
                        'priceCurrency' => 'AUD',
                        'availability' => 'https://schema.org/InStock',
                        'url' => '/products/frame-kit?variant=111',
                    ],
                    [
                        '@type' => 'Offer',
                        'name' => 'Black / 350mm',
                        'price' => 270,
                        'priceCurrency' => 'AUD',
                        'availability' => 'https://schema.org/OutOfStock',
                        'url' => '/products/frame-kit?variant=222',
                    ],
                ],
            ],
        ];
    }

    public function test_parse_schema_org_selects_offer_matching_url_variant(): void
    {
        $jsonLd = collect($this->multiVariantJsonLd());
        $url = 'https://store.example.com/products/frame-kit?_pos=1&variant=222';

        $this->assertSame('270', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', $url));
        $this->assertSame('https://schema.org/OutOfStock', SchemaOrgService::parseSchemaOrg($jsonLd, 'availability', $url));
    }

    public function test_parse_schema_org_selects_offer_matching_absolute_offer_url(): void
    {
        $jsonLd = $this->multiVariantJsonLd();
        data_set($jsonLd, '0.offers.1.url', 'https://store.example.com/products/frame-kit?variant=222');

        $this->assertSame('270', SchemaOrgService::parseSchemaOrg(
            collect($jsonLd),
            'price',
            'https://store.example.com/products/frame-kit?variant=222',
        ));
    }

    public function test_parse_schema_org_falls_back_to_first_offer_without_matching_variant(): void
    {
        $jsonLd = collect($this->multiVariantJsonLd());

        $this->assertSame('250', SchemaOrgService::parseSchemaOrg($jsonLd, 'price'));
        $this->assertSame('250', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://store.example.com/products/frame-kit'));
        $this->assertSame('250', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://store.example.com/products/frame-kit?variant=999'));
    }

    public function test_parse_schema_org_matches_offer_by_any_query_parameters(): void
    {
        $jsonLd = collect([[
            '@type' => 'Product',
            'name' => 'Hoodie',
            'offers' => [
                ['@type' => 'Offer', 'price' => '40', 'url' => 'https://shop.example.com/hoodie/?attribute_pa_colour=red&attribute_pa_size=m'],
                ['@type' => 'Offer', 'price' => '45', 'url' => 'https://shop.example.com/hoodie/?attribute_pa_colour=black&attribute_pa_size=m'],
                ['@type' => 'Offer', 'price' => '50', 'url' => 'https://shop.example.com/hoodie/?attribute_pa_colour=black&attribute_pa_size=xl'],
            ],
        ]]);

        $url = 'https://shop.example.com/hoodie/?utm_source=x&attribute_pa_size=XL&attribute_pa_colour=black';

        $this->assertSame('50', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', $url));
    }

    public function test_parse_schema_org_ignores_offer_urls_without_query_parameters(): void
    {
        $jsonLd = collect([[
            '@type' => 'Product',
            'offers' => [
                ['@type' => 'Offer', 'price' => '10', 'url' => 'https://shop.example.com/widget'],
                ['@type' => 'Offer', 'price' => '20', 'url' => 'https://shop.example.com/widget'],
            ],
        ]]);

        $this->assertSame('10', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/widget?ref=abc'));
    }

    public function test_parse_schema_org_matches_offer_by_product_code_in_url(): void
    {
        $jsonLd = collect([[
            '@type' => 'Product',
            'offers' => [
                ['@type' => 'Offer', 'price' => '250', 'sku' => 'LDO-300-BLUE'],
                ['@type' => 'Offer', 'price' => '270', 'sku' => 'LDO-350-BLACK'],
                ['@type' => 'Offer', 'price' => '280', 'gtin13' => 9312345678901],
            ],
        ]]);

        $this->assertSame('270', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/p?sku=ldo-350-black'));
        $this->assertSame('280', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/p?code=9312345678901'));
    }

    public function test_parse_schema_org_falls_back_when_match_is_ambiguous(): void
    {
        $jsonLd = collect([[
            '@type' => 'Product',
            'offers' => [
                ['@type' => 'Offer', 'price' => '10', 'sku' => 'OTHER', 'url' => '/p?colour=blue'],
                ['@type' => 'Offer', 'price' => '20', 'sku' => 'SHARED', 'url' => '/p?colour=red'],
                ['@type' => 'Offer', 'price' => '30', 'sku' => 'SHARED', 'url' => '/p?colour=red'],
            ],
        ]]);

        $this->assertSame('10', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/p?colour=red'));
        $this->assertSame('10', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/p?sku=SHARED'));
    }

    /**
     * Google's recommended variant markup: a ProductGroup whose hasVariant lists each variant Product.
     */
    private function productGroupJsonLd(): array
    {
        return [[
            '@type' => 'ProductGroup',
            'name' => 'Frame Kit',
            'description' => 'A frame kit.',
            'image' => 'https://shop.example.com/kit.jpg',
            'productGroupID' => 'KIT',
            'hasVariant' => [
                [
                    '@type' => 'Product',
                    'name' => 'Frame Kit Blue',
                    'sku' => 'KIT-BLUE',
                    'url' => 'https://shop.example.com/kit?variant=111',
                    'offers' => ['@type' => 'Offer', 'price' => '250', 'priceCurrency' => 'AUD', 'availability' => 'https://schema.org/InStock'],
                ],
                [
                    '@type' => 'Product',
                    'name' => 'Frame Kit Black',
                    'sku' => 'KIT-BLACK',
                    'url' => 'https://shop.example.com/kit?variant=222',
                    'offers' => ['@type' => 'Offer', 'price' => '270', 'priceCurrency' => 'AUD', 'availability' => 'https://schema.org/OutOfStock'],
                ],
            ],
        ]];
    }

    public function test_parse_schema_org_reads_product_group_variants(): void
    {
        $jsonLd = collect($this->productGroupJsonLd());

        $this->assertSame('Frame Kit', SchemaOrgService::parseSchemaOrg($jsonLd, 'title'));
        $this->assertSame('https://shop.example.com/kit.jpg', SchemaOrgService::parseSchemaOrg($jsonLd, 'image'));
        $this->assertSame('250', SchemaOrgService::parseSchemaOrg($jsonLd, 'price'));
        $this->assertSame('AUD', SchemaOrgService::parseSchemaOrg($jsonLd, 'price_currency'));

        $this->assertSame('270', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/kit?variant=222'));
        $this->assertSame('https://schema.org/OutOfStock', SchemaOrgService::parseSchemaOrg($jsonLd, 'availability', 'https://shop.example.com/kit?variant=222'));
        $this->assertSame('270', SchemaOrgService::parseSchemaOrg($jsonLd, 'price', 'https://shop.example.com/kit?sku=KIT-BLACK'));
    }
}
