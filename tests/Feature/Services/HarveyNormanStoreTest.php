<?php

namespace Tests\Feature\Services;

use App\Console\Commands\CreateStores;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HarveyNormanStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_preset_reads_the_product_page(): void
    {
        config()->set('price_buddy.scraper_api_url', 'http://scraper:3000');
        Http::preventStrayRequests();
        $html = file_get_contents(base_path('tests/Fixtures/HarveyNorman/product.html'));
        Http::fake([
            // The scraper service reports the page it ended on as `url`.
            'http://scraper:3000/api/article*' => fn (Request $request) => Http::response(['url' => $request['url'], 'fullContent' => $html]),
        ]);
        $this->artisan(CreateStores::COMMAND, ['country' => 'australia'])->assertExitCode(0);

        $result = ScrapeUrl::new('https://www.harveynorman.com.au/dyson-v8-origin-stick-vacuum.html')->setMaxAttempts(1)->scrape();

        $this->assertSame('harvey-norman', $result['store']->slug);
        $this->assertSame('Dyson V8 Origin Stick Vacuum', $result['title']);
        $this->assertSame('324', (string) $result['price']);
        $this->assertSame('https://hnau.imgix.net/media/catalog/product/v/8/v8_origin_3q_72_rgb.jpg', $result['image']);
    }
}
