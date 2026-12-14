<?php

namespace Tests\Unit\Services\Scrapers;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;
use App\Models\ScraperProviderInstance;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Tests\TestCase;

class ProviderMetadataTest extends TestCase
{
    public function test_every_registered_type_has_metadata(): void
    {
        foreach (resolve(ScraperProviderRegistry::class)->types() as $type) {
            $meta = $type->metadata();
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $meta->monogram);
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $meta->colour);
            $this->assertStringNotContainsString('billed', $type->description());
        }
    }

    public function test_scavio_lists_its_sites_and_product_data_kind(): void
    {
        $meta = resolve(ScraperProviderRegistry::class)->type('scavio')->metadata();

        $this->assertSame(ScraperProviderKind::ProductData, $meta->kind);
        $this->assertSame(['Amazon', 'Walmart'], $meta->sites);
        $this->assertFalse($meta->returnsHtml);
    }

    public function test_paid_vendor_has_features_urls_and_search_text(): void
    {
        config(['affiliates.enabled' => false]);

        $type = resolve(ScraperProviderRegistry::class)->type('scrapfly');
        $meta = $type->metadata();

        $this->assertSame(ScraperProviderKind::FetchApi, $meta->kind);
        $this->assertSame(ScraperProviderCost::Paid, $meta->cost);
        $this->assertNull($meta->sites);
        $this->assertSame('https://scrapfly.io/pricing', $meta->pricingUrl);
        $this->assertStringContainsString('anti-bot bypass', $meta->searchText($type->typeLabel()));
        $this->assertStringContainsString('scrapfly', $meta->searchText($type->typeLabel()));
    }

    public function test_custom_types_are_self_hosted_without_urls(): void
    {
        $registry = resolve(ScraperProviderRegistry::class);

        foreach (['custom_fetch_api', 'custom_proxy'] as $key) {
            $meta = $registry->type($key)->metadata();
            $this->assertSame(ScraperProviderCost::SelfHosted, $meta->cost);
            $this->assertNull($meta->docsUrl);
            $this->assertNull($meta->pricingUrl);
            $this->assertNull($meta->signupUrl);
        }

        $this->assertSame(ScraperProviderKind::Proxy, $registry->type('custom_proxy')->metadata()->kind);
    }

    public function test_custom_proxy_summary_is_host_and_port(): void
    {
        $type = clone resolve(ScraperProviderRegistry::class)->type('custom_proxy');
        $type->bindInstance(new ScraperProviderInstance(['settings' => ['host' => 'p.example', 'port' => '8080']]));

        $this->assertSame('p.example:8080', $type->summary());
    }

    public function test_custom_fetch_api_summary_is_the_endpoint_host(): void
    {
        $type = clone resolve(ScraperProviderRegistry::class)->type('custom_fetch_api');
        $type->bindInstance(new ScraperProviderInstance(['settings' => ['endpoint' => 'https://api.shop-a.example/v1?x=1']]));

        $this->assertSame('api.shop-a.example', $type->summary());
    }

    public function test_vendor_presets_have_no_summary(): void
    {
        $this->assertNull(resolve(ScraperProviderRegistry::class)->type('scrapingbee')->summary());
    }
}
