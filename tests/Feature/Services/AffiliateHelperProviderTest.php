<?php

namespace Tests\Feature\Services;

use App\Services\Helpers\AffiliateHelper;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Tests\TestCase;

class AffiliateHelperProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'affiliates.enabled' => true,
            'affiliates.providers' => [
                'zenrows' => ['query_params' => ['ref' => 'pricebuddy']],
                'firecrawl' => ['query_params' => ['via' => 'pricebuddy', 'dub_id' => 'abc']],
            ],
        ]);
    }

    public function test_appends_provider_query_params(): void
    {
        $this->assertSame(
            'https://www.zenrows.com/pricing?ref=pricebuddy',
            AffiliateHelper::new()->parseProviderUrl('zenrows', 'https://www.zenrows.com/pricing'),
        );

        $this->assertSame(
            'https://www.firecrawl.dev/pricing?via=pricebuddy&dub_id=abc',
            AffiliateHelper::new()->parseProviderUrl('firecrawl', 'https://www.firecrawl.dev/pricing'),
        );
    }

    public function test_keeps_existing_query_and_fragment(): void
    {
        $this->assertSame(
            'https://www.zenrows.com/pricing?plan=pro&ref=existing#faq',
            AffiliateHelper::new()->parseProviderUrl('zenrows', 'https://www.zenrows.com/pricing?plan=pro&ref=existing#faq'),
        );
    }

    public function test_returns_url_unchanged_when_affiliates_are_disabled(): void
    {
        config(['affiliates.enabled' => false]);

        $this->assertSame(
            'https://www.zenrows.com/pricing',
            AffiliateHelper::new()->parseProviderUrl('zenrows', 'https://www.zenrows.com/pricing'),
        );
    }

    public function test_returns_url_unchanged_for_a_provider_without_config(): void
    {
        $this->assertSame(
            'https://scrapfly.io/pricing',
            AffiliateHelper::new()->parseProviderUrl('scrapfly', 'https://scrapfly.io/pricing'),
        );
    }

    public function test_has_provider_affiliate(): void
    {
        $this->assertTrue(AffiliateHelper::new()->hasProviderAffiliate('zenrows'));
        $this->assertFalse(AffiliateHelper::new()->hasProviderAffiliate('scrapfly'));

        config(['affiliates.enabled' => false]);

        $this->assertFalse(AffiliateHelper::new()->hasProviderAffiliate('zenrows'));
    }

    public function test_returns_null_for_a_null_url(): void
    {
        $this->assertNull(AffiliateHelper::new()->parseProviderUrl('zenrows', null));
    }

    public function test_provider_metadata_links_carry_the_affiliate_params(): void
    {
        $meta = resolve(ScraperProviderRegistry::class)->type('zenrows')->metadata();

        $this->assertSame('https://www.zenrows.com/pricing?ref=pricebuddy', $meta->pricingUrl);
        $this->assertSame('https://app.zenrows.com/register?ref=pricebuddy', $meta->signupUrl);
        $this->assertStringContainsString('ref=pricebuddy', (string) $meta->docsUrl);
    }

    public function test_provider_metadata_links_are_plain_when_affiliates_are_disabled(): void
    {
        config(['affiliates.enabled' => false]);

        $meta = resolve(ScraperProviderRegistry::class)->type('zenrows')->metadata();

        $this->assertSame('https://www.zenrows.com/pricing', $meta->pricingUrl);
        $this->assertSame('https://app.zenrows.com/register', $meta->signupUrl);
    }
}
