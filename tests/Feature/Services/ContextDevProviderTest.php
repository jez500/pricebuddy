<?php

namespace Tests\Feature\Services;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\Providers\ScraperProviderUnavailableException;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContextDevProviderTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = 'https://example.com/product?id=7';

    private const string API = 'https://api.context.dev/v1/web/scrape';

    private const string PAGE = '<html><title>Café</title><span class="price">$9.99</span><span class="stock">InStock</span></html>';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        ScraperProviderInstance::factory()->type('contextdev')->enabled()->create([
            'key' => 'shop',
            'name' => 'My shop',
            'settings' => ['api_key' => Crypt::encryptString('test-key')],
        ]);
    }

    public function test_store_strategies_read_fresh_html(): void
    {
        Http::fake([self::API => Http::response(['html' => ['success' => true, 'data' => self::PAGE]])]);
        $store = Store::factory()->create([
            'domains' => [['domain' => 'example.com']],
            'scrape_strategy' => [
                'title' => ['type' => 'selector', 'value' => 'title'],
                'price' => ['type' => 'selector', 'value' => '.price'],
                'availability' => ['type' => 'selector', 'value' => '.stock'],
            ],
            'settings' => ['scraper_service' => 'shop'],
        ]);

        $result = ScrapeUrl::new(self::URL)->setSendUiNotifications(false)->scrape(['store' => $store, 'use_cache' => false]);

        $this->assertSame('Café', $result['title']);
        $this->assertSame('$9.99', $result['price']);
        $this->assertSame('InStock', $result['availability']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::API
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request->data() === ['formats' => ['html' => true], 'maxAgeMs' => 0, 'url' => self::URL]);
    }

    public function test_transfer_limit_handles_known_and_unknown_content_lengths(): void
    {
        $scraper = resolve(ScraperProviderRegistry::class)->get('shop')->makeScraper();
        $options = $scraper->getRequest()->getOptions();
        $limit = 8 * 1024 * 1024;
        $this->assertArrayNotHasKey(CURLOPT_MAXFILESIZE, $options['curl'] ?? []);
        $this->assertFalse($options['progress']($limit, $limit));
        $this->assertTrue($options['progress']($limit + 1, 0));
        $this->assertTrue($options['progress'](0, $limit + 1));
    }

    public function test_bad_responses_are_never_cached(): void
    {
        Http::fake([self::API => Http::sequence()
            ->push(['html' => ['success' => false, 'data' => self::PAGE]])
            ->push(['html' => ['success' => true, 'data' => '  ']])
            ->push(['success' => false, 'html' => ['success' => true, 'data' => self::PAGE]])
            ->push(['html' => ['success' => true, 'data' => '<p>test-key</p>']])
            ->push(['html' => ['success' => true, 'data' => str_repeat('a', 8 * 1024 * 1024)]])
            ->push('invalid')
            ->push('', 302, ['Location' => 'https://other.example'])
            ->push(['message' => 'test-key'], 401)
            ->push([], 429)
            ->push([], 500)]);
        $provider = resolve(ScraperProviderRegistry::class)->get('shop');

        for ($i = 0; $i < 10; $i++) {
            $scrape = $provider->makeScraper()->from(self::URL)->setUseCache(true)->get();
            $this->assertSame('', $scrape->getBody());
            $this->assertNotEmpty($scrape->getErrors());
            $this->assertStringNotContainsString('test-key', serialize($scrape->getErrors()));
        }
        Http::assertSentCount(10);
    }

    public function test_private_targets_and_embedded_credentials_are_refused(): void
    {
        Http::fake();
        $provider = resolve(ScraperProviderRegistry::class)->get('shop');
        foreach (['localhost', '127.1', '10.1', '2130706433', '[::1]', 'user:pass@example.com'] as $host) {
            $this->assertNotEmpty($provider->makeScraper()->from('https://'.$host.'/')->get()->getErrors());
        }
        Http::assertNothingSent();
    }

    public function test_malformed_key_is_blocked_before_transport(): void
    {
        Http::fake();
        $provider = resolve(ScraperProviderRegistry::class)->get('shop');
        $provider->instance()->settings = ['api_key' => Crypt::encryptString("bad\r\nkey")];
        $this->assertFalse($provider->isConfigured());
        try {
            $provider->makeScraper()->from(self::URL)->get();
            $this->fail('A malformed key must prevent the request.');
        } catch (ScraperProviderUnavailableException) {
            Http::assertNothingSent();
        }
    }

    public function test_removing_a_key_blocks_cached_results(): void
    {
        Http::fake([self::API => Http::response(['html' => ['success' => true, 'data' => self::PAGE]])]);
        $registry = resolve(ScraperProviderRegistry::class);
        $provider = $registry->get('shop');
        $first = $provider->makeScraper()->from(self::URL)->setUseCache(true)->get();
        $this->assertSame(self::PAGE, $first->getBody());
        $provider->instance()->settings = ['api_key' => Crypt::encryptString('rotated')];
        $provider->makeScraper()->from(self::URL)->setUseCache(true)->get();
        Http::assertSentCount(2);
        $provider->instance()->settings = [];
        $this->expectException(ScraperProviderUnavailableException::class);
        $provider->makeScraper()->from(self::URL)->setUseCache(true)->get();
    }
}
