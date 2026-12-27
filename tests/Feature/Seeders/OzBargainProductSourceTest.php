<?php

namespace Tests\Feature\Seeders;

use App\Models\ProductSource;
use Database\Seeders\ProductSourceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OzBargainProductSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_reads_the_deals_that_are_on_through_the_browser(): void
    {
        config()->set('price_buddy.scraper_api_url', 'http://scraper:3000');
        Http::preventStrayRequests();
        Http::fake([
            'http://scraper:3000/api/article*' => fn (Request $request) => Http::response(['url' => $request['url'], 'fullContent' => $this->searchPage()]),
        ]);
        $this->seed(ProductSourceSeeder::class);

        $results = ProductSource::query()->where('name', 'OzBargain')->firstOrFail()->search('Google Pixel 9');

        $this->assertSame([
            ['title' => 'Google Pixel 9 128GB $899 @ Example Store', 'url' => 'https://store.example.com/pixel-9?colour=black&size=128'],
        ], $results->map(fn (array $result): array => ['title' => $result['title'], 'url' => $result['url']])->all());
    }

    /**
     * The markup of a search page, with one deal that is over and one that is on.
     */
    protected function searchPage(): string
    {
        return <<<'HTML'
<html><head><title>Google Pixel 9 - OzBargain Search</title></head><body><dl class="search-results">
<dt class="title"><div class="foxshot-container small"><a href="/node/1" rel="noopener nofollow" title="Link: https://over.example.com/pixel-9"><img src="/1.jpg" alt="Google Pixel 9 $799 @ Ended Store"></a></div> <span class="tagger expired">out of stock</span> <a href="/node/1">Google Pixel 9 $799 @ Ended Store</a></dt>
<dd><p>A deal that is over.</p></dd>
<dt class="title"><div class="foxshot-container small"><a href="/node/2" rel="noopener nofollow" title="Link: https://store.example.com/pixel-9?colour=black&amp;size=128"><img src="/2.jpg" alt="Google Pixel 9 128GB $899 @ Example Store"></a></div> <a href="/node/2">Google Pixel 9 128GB $899 @ Example Store</a></dt>
<dd><p>A deal that is on.</p></dd>
</dl></body></html>
HTML;
    }
}
