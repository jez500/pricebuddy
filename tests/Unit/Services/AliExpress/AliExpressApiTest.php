<?php

namespace Tests\Unit\Services\AliExpress;

use App\Services\AliExpress\AliExpressApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AliExpressApiTest extends TestCase
{
    public function test_the_signature_matches_the_open_platform_sdk(): void
    {
        // Worked out with the HMAC-SHA256 signing of the official iop SDK.
        $parameters = [
            'tracking_id' => 'default',
            'app_key' => '12345',
            'format' => 'json',
            'method' => 'aliexpress.affiliate.productdetail.get',
            'sign_method' => 'sha256',
            'timestamp' => '1700000000000',
            'product_ids' => '1005003378019857',
            'target_currency' => 'EUR',
            'target_language' => 'EN',
        ];

        $this->assertSame(
            '3BFD60982E8568DBDB69989E0A58D25F69C4075F8ABB08783BEB4902212F87E9',
            AliExpressApi::sign('secret', $parameters),
        );
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function productUrls(): array
    {
        return [
            'item page' => ['https://it.aliexpress.com/item/1005003378019857.html', '1005003378019857'],
            'with query' => ['https://www.aliexpress.com/item/1005003378019857.html?spm=a2g0o&gatewayAdapt=glo2ita', '1005003378019857'],
            'without .html' => ['https://de.aliexpress.com/item/1005003378019857', '1005003378019857'],
            'mobile' => ['https://m.aliexpress.com/item/1005003378019857.html', '1005003378019857'],
            'store page' => ['https://it.aliexpress.com/store/1101234567', null],
            'search' => ['https://it.aliexpress.com/w/wholesale-mini-pc.html', null],
        ];
    }

    #[DataProvider('productUrls')]
    public function test_the_product_id_is_read_from_the_url(string $url, ?string $productId): void
    {
        $this->assertSame($productId, AliExpressApi::productId($url));
    }

    public function test_only_aliexpress_product_pages_are_product_urls(): void
    {
        $this->assertTrue(AliExpressApi::isProductUrl('https://it.aliexpress.com/item/1005003378019857.html'));
        $this->assertTrue(AliExpressApi::isProductUrl('https://www.aliexpress.us/item/1005003378019857.html'));
        $this->assertFalse(AliExpressApi::isProductUrl('https://it.aliexpress.com/store/1101234567'));
        $this->assertFalse(AliExpressApi::isProductUrl('https://example.com/item/1005003378019857.html'));
        $this->assertFalse(AliExpressApi::isProductUrl('https://aliexpress.com.example.com/item/1005003378019857.html'));
    }
}
