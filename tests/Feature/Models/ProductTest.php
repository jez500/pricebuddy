<?php

namespace Tests\Feature\Models;

use App\Dto\PriceCacheDto;
use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Enums\Trend;
use App\Models\Price;
use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    const DEFAULT_URL = 'https://example.com';

    public function test_product_has_urls()
    {
        $this->assertIsString(self::DEFAULT_URL);
        $product = $this->createOneProductWithUrlAndPrices();

        $url = $product->urls->first();
        $this->assertInstanceOf(Url::class, $url);
        $this->assertEquals(self::DEFAULT_URL, $url->url);
    }

    public function test_product_belongs_to_user()
    {
        $user = User::factory()->create();
        $product = Product::factory()->createOne(['user_id' => $user->id]);

        $this->assertEquals($user->id, $product->user->id);
    }

    public function test_product_has_prices_through_urls()
    {
        $product = $this->createOneProductWithUrlAndPrices();

        foreach ($product->prices as $price) {
            $this->assertInstanceOf(Price::class, $price);
            $this->assertIsFloat($price->price);
        }
    }

    public function test_scope_published()
    {
        $publishedProduct = Product::factory()->setStatus(Statuses::Published)->createOne();
        $archivedProduct = Product::factory()->setStatus(Statuses::Archived)->createOne();

        $this->assertTrue(Product::published()->get()->contains($publishedProduct));
        $this->assertFalse(Product::published()->get()->contains($archivedProduct));
    }

    public function test_scope_current_user()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $product = Product::factory()->create(['user_id' => $user->id]);
        $otherProduct = Product::factory()->create(['user_id' => 999999]);

        $this->assertTrue(Product::currentUser()->get()->contains($product));
        $this->assertFalse(Product::currentUser()->get()->contains($otherProduct));
    }

    public function test_scope_lowest_price_in_days()
    {
        $this->markTestSkipped('Scope needs more work');

        //        // 60 is not the lowest price in the last 7 days
        //        $product = $this->createOneProductWithUrlAndPrices(prices: [30, 50, 40, 29, 60, 30]);
        //        $this->assertFalse(Product::lowestPriceInDays(4)->get()->contains($product));
        //        $product->delete();
        //
        //        // 60 is not the lowest price in the last 7 days
        //        $product = $this->createOneProductWithUrlAndPrices(prices: [29, 50, 40, 50, 60, 30]);
        //        $this->assertTrue(Product::lowestPriceInDays(4)->get()->contains($product));
        //        $product->delete();
        //
        //        // 60 is not the lowest price in the last 7 days
        //        $product = $this->createOneProductWithUrlAndPrices(prices: [50, 40, 50, 30]);
        //        $this->assertTrue(Product::lowestPriceInDays(7)->get()->contains($product));
    }

    public function test_price_trend_for_lowest_priced_store()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [60, 60, 30]);
        $this->assertSame(Trend::Lowest->value, $product->trend);

        $product = $this->createOneProductWithUrlAndPrices(prices: [60, 50, 30, 40]);
        $this->assertSame(Trend::Down->value, $product->trend);

        $product = $this->createOneProductWithUrlAndPrices(prices: [60, 60, 70]);
        $this->assertSame(Trend::Up->value, $product->trend);

        $product = $this->createOneProductWithUrlAndPrices(prices: [60, 59, 61, 60]);
        $this->assertSame(Trend::None->value, $product->trend);
    }

    public function test_price_aggregates_for_lowest_priced_store()
    {
        SettingsHelper::setSetting('default_locale_settings', ['locale' => 'en', 'currency' => 'USD']);

        $product = $this->createOneProductWithUrlAndPrices(prices: [50, 60, 70]);

        $aggregates = $product->price_aggregates;
        $this->assertSame('$50.00', $aggregates['min']);
        $this->assertSame('$70.00', $aggregates['max']);
        $this->assertSame('$60.00', $aggregates['avg']);
    }

    public function test_primary_image_with_fallback()
    {
        $product = $this->createOneProductWithUrlAndPrices(attrs: ['image' => '']);
        $this->assertEquals(asset('/images/placeholder.png'), $product->primary_image);

        $product->update(['image' => 'https://example.com/image.png']);
        $this->assertEquals('https://example.com/image.png', $product->primary_image);
    }

    /**
     * A store can save a relative image path, such as a local image proxy. A
     * relative path does not load in an email or a chat message.
     */
    public function test_relative_image_paths_become_absolute_urls()
    {
        $product = $this->createOneProductWithUrlAndPrices(attrs: ['image' => '/proxy.php?u=https://cdn.example.com/a.png']);

        $this->assertSame(url('/proxy.php?u=https://cdn.example.com/a.png'), $product->primary_image);
        $this->assertSame(url('/proxy.php?u=https://cdn.example.com/a.png'), $product->absoluteImageUrl());
        $this->assertStringStartsWith('http', $product->absoluteImageUrl());

        $product->update(['image' => '//cdn.example.com/a.png']);
        $this->assertSame('//cdn.example.com/a.png', $product->absoluteImageUrl());

        $product->update(['image' => '']);
        $this->assertNull($product->absoluteImageUrl());
    }

    /**
     * Emails use the absolute image URL, so it must not keep invisible characters either.
     */
    public function test_absolute_image_url_removes_control_characters()
    {
        $product = $this->createOneProductWithUrlAndPrices(attrs: ['image' => "\u{200B}/proxy.php?u=a.png\n"]);
        $this->assertSame(url('/proxy.php?u=a.png'), $product->absoluteImageUrl());

        $product->update(['image' => "https://cdn.example.com/a\t.png "]);
        $this->assertSame('https://cdn.example.com/a.png', $product->absoluteImageUrl());

        $product->update(['image' => " \n\u{200B}"]);
        $this->assertNull($product->absoluteImageUrl());
    }

    /**
     * A zero width joiner is part of an emoji, so removing it changes the file name.
     */
    public function test_absolute_image_url_keeps_joiners()
    {
        $image = "https://cdn.example.com/\u{1F469}\u{200D}\u{1F4BB}.png";
        $product = $this->createOneProductWithUrlAndPrices(attrs: ['image' => $image]);

        $this->assertSame($image, $product->absoluteImageUrl());
    }

    public function test_short_version_of_product_title()
    {
        $product = $this->createOneProductWithUrlAndPrices(attrs: ['title' => 'This is a very long product title that should be shortened']);
        $this->assertEquals('This is a very long...', $product->title_short);
    }

    public function test_view_url_for_product()
    {
        $product = $this->createOneProductWithUrlAndPrices();
        $this->assertSame('/admin/products/'.$product->getKey(), $product->view_url);
    }

    public function test_key_urls_for_product()
    {
        $product = $this->createOneProductWithUrlAndPrices();
        $actionUrls = $product->action_urls;
        $base = '/admin/products/'.$product->getKey();

        $this->assertSame($base, $actionUrls['view']);
        $this->assertSame($base.'/edit', $actionUrls['edit']);
        $this->assertSame($base.'/fetch', $actionUrls['fetch']); // deprecated, uses livewire.
    }

    public function test_price_cache_is_sorted_by_unit_price()
    {
        $product = Product::factory()->createOne(
            ['price_cache' => [
                ['price' => 20, 'unit_price' => 20, 'history' => []],
                ['price' => 10, 'unit_price' => 10, 'history' => []],
                ['price' => 30, 'unit_price' => 30, 'history' => []],
            ]]);

        $priceCache = $product->getPriceCache();
        $this->assertEquals(10.0, $priceCache->first()->getUnitPrice());
        $this->assertEquals(30.0, $priceCache->last()->getUnitPrice());
    }

    public function test_price_cache_aggregate_calculates_correctly()
    {
        $product = Product::factory()->create(['price_cache' => [
            ['price' => 20, 'history' => [5, 30, 25]],
            ['price' => 10, 'history' => [30, 20, 10]],
            ['price' => 30, 'history' => [50, 20, 20]],
        ]]);

        $this->assertEquals(23.33, $product->getPriceCacheAggregate('avg'));
        $this->assertEquals(50, $product->getPriceCacheAggregate('max'));
        $this->assertEquals(5, $product->getPriceCacheAggregate('min'));
    }

    public function test_build_price_cache_creates_correct_structure()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = $this->createOneProductWithUrlAndPrices(prices: [20.2, 30.3, 5.1]);
        Url::factory()->withPrices([30.1, 20.2, 20.2])->createOne(['product_id' => $product->getKey(), 'url' => 'https://example-other.com']);
        Url::factory()->withPrices([30.1, 20.2, 21.2])->createOne(['product_id' => $product->getKey(), 'url' => 'https://example-other2.com']);

        $priceCache = $product->buildPriceCache();

        $this->assertCount(3, $priceCache);
        $first = $priceCache->first();
        $firstStore = Store::find($first['store_id']);
        $this->assertInstanceOf(Store::class, $firstStore);
        $this->assertIsInt($first['store_id']);
        $this->assertSame($firstStore->name, $first['store_name']);

        $firstUrl = Url::find($first['url_id']);
        $this->assertInstanceOf(Url::class, $firstUrl);
        $this->assertIsInt($first['url_id']);
        $this->assertSame($firstUrl->url, $first['url']);

        $this->assertSame('lowest', $first['trend']);
        $this->assertSame(5.1, $first['price']);
        $this->assertSame([
            '2025-01-07' => 20.2,
            '2025-01-08' => 30.3,
            '2025-01-09' => 5.1,
        ], $first['history']);

        $product->updatePriceCache();
        $this->assertSame($priceCache->toArray(), $product->price_cache);
    }

    public function test_update_price_cache_uses_the_latest_timestamp_when_price_ids_are_out_of_order(): void
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 3, 12));
        $product = $this->createOneProductWithUrlAndPrices(prices: [40, 20]);
        $url = $product->urls()->firstOrFail();
        $prices = $url->prices()->reorder()->orderBy('id')->get();

        $prices[0]->forceFill([
            'created_at' => Carbon::parse('2025-01-02 12:00:00'),
            'price' => 50,
            'unit_price' => 25,
        ])->saveQuietly();
        $prices[1]->forceFill([
            'created_at' => Carbon::parse('2025-01-01 12:00:00'),
            'price' => 40,
            'unit_price' => 20,
        ])->saveQuietly();

        $product->updatePriceCache();

        $priceCache = $product->fresh()->price_cache[0];
        // The JSON cast drops a zero fraction, so compare the values as floats.
        $this->assertSame(50.0, (float) $priceCache['price']);
        $this->assertSame(25.0, (float) $priceCache['unit_price']);
        $this->assertSame('2025-01-02 12:00:00', $priceCache['last_scrape']);
        $this->assertSame(25.0, $product->fresh()->current_price);
    }

    public function test_build_price_cache_includes_unit_price_and_factor()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com', [12, 18, 24], priceFactor: 6)
            ->createOne();

        $priceCache = $product->buildPriceCache();

        $this->assertCount(1, $priceCache);
        $first = $priceCache->first();
        $this->assertEquals(6, $first['price_factor']);
        $this->assertEquals(4.0, $first['unit_price']);
    }

    public function test_build_price_cache_includes_unit_of_measure()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com', [12, 18, 24])
            ->createOne(['unit_of_measure' => 'tablets']);

        $priceCache = $product->buildPriceCache();

        $this->assertCount(1, $priceCache);
        $this->assertSame('tablets', $priceCache->first()['unit_of_measure']);
    }

    public function test_build_price_cache_unit_of_measure_null_by_default()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com', [12, 18, 24])
            ->createOne();

        $priceCache = $product->buildPriceCache();

        $this->assertNull($priceCache->first()['unit_of_measure']);
    }

    public function test_all_prices_query_returns_correct_data()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [30, 40, 50]);

        $prices = $product->getAllPricesQuery()->get();

        $this->assertCount(3, $prices);

        foreach ($prices as $price) {
            $this->assertIsFloat($price->price);
            $this->assertIsInt($price->store_id);
            $this->assertIsInt($price->url_id);
            $this->assertIsString($price->created_at);
        }
    }

    public function test_update_all_cache()
    {
        Http::fake([
            self::DEFAULT_URL => Http::response(View::make('tests.product-page', ['price' => '$15.00'])->render()),
            'https://example-foo.com' => Http::response(View::make('tests.product-page', ['price' => '$20.00'])->render()),
            'https://example-bar.com' => Http::response(View::make('tests.product-page', ['price' => '$30.00'])->render()),
        ]);

        $product = $this->createOneProductWithUrlAndPrices(prices: [10, 20, 30]);
        Url::factory()->withPrices([30, 20, 20])->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example-foo.com',
            'store_id' => Store::factory()->createOne(['domains' => ['domain' => 'example-foo.com']])->getKey(),
        ]);
        Url::factory()->withPrices([30, 20, 20])->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example-bar.com',
            'store_id' => Store::factory()->createOne(['domains' => ['domain' => 'example-bar.com']])->getKey(),
        ]);

        $product->updatePrices();

        $this->assertSame([15.0, 20.0, 30.0], $product->getPriceCache()->map(fn ($item) => $item->getPrice())->toArray());
    }

    public function test_price_history_returns_correct_data()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [10, 20, 30]);
        $url = $product->urls->first();

        $history = $product->getPriceHistory();
        $this->assertCount(1, $history);
        $this->assertArrayHasKey($url->getKey(), $history);
        $this->assertEquals(30, $history[$url->id]->last());
    }

    public function test_unit_price_history_returns_persisted_unit_prices()
    {
        $product = Product::factory()
            ->addUrlWithPrices(self::DEFAULT_URL, [12, 18, 24], priceFactor: 6)
            ->createOne();

        $url = $product->urls->first();
        $history = $product->getPriceHistory('unit_price');

        $this->assertCount(1, $history);
        $this->assertArrayHasKey($url->id, $history);
        $this->assertEquals(4.0, $history[$url->id]->last());

        $url->update(['price_factor' => 12]);
        $url->syncStoredPricesForCurrentFactor();

        $updatedHistory = $product->fresh()->getPriceHistory('unit_price');

        $this->assertEquals(1.0, $updatedHistory[$url->id]->first());
        $this->assertEquals(2.0, $updatedHistory[$url->id]->last());
    }

    public function test_price_history_with_single_price_extended_back_one_day()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [20]);
        $url = $product->urls->first();

        $history = $product->getPriceHistory();
        $this->assertCount(1, $history);
        $this->assertArrayHasKey($url->id, $history);
        $this->assertCount(2, $history[$url->id]);
        $this->assertEquals(20.0, $history[$url->id]->first());
    }

    public function test_price_history_excludes_zero_prices()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [20, 0, 20]);
        $url = $product->urls->first();

        $history = $product->getPriceHistory();
        $this->assertCount(1, $history);
        $this->assertArrayHasKey($url->id, $history);
        $this->assertEquals(20.0, $history[$url->id]->last());
    }

    public function test_price_cache_dto()
    {
        $product = Product::factory()->addUrlsAndPrices(3, 3)->createOne();
        $this->assertCount(3, $product->urls);
        $this->assertCount(9, $product->prices);

        $cache = $product->refresh()->getPriceCache();
        $this->assertCount(3, $cache);

        /** @var PriceCacheDto $firstItem */
        $firstItem = $cache->first();

        $this->assertIsInt($firstItem->getStoreId());
        $this->assertIsString($firstItem->getStoreName());
        $this->assertIsInt($firstItem->getUrlId());
        $this->assertIsString($firstItem->getUrl());
        $this->assertTrue(in_array($firstItem->getTrend(), ['up', 'down', 'lowest', 'none']));
        $this->assertIsFloat($firstItem->getPrice());
        $this->assertInstanceOf(Collection::class, $firstItem->getHistory());
    }

    public function test_should_notify_on_price()
    {
        $product = $this->createOneProductWithUrlAndPrices(
            prices: [30, 50],
            attrs: [
                'notify_price' => 50.0,
                'notify_percent' => null,
            ]);

        $this->assertTrue($product->shouldNotifyOnPrice(new Price(['price' => 49.99])));
        $this->assertTrue($product->shouldNotifyOnPrice(new Price(['price' => 50])));
        $this->assertFalse($product->shouldNotifyOnPrice(new Price(['price' => 60.01])));

        $product = $this->createOneProductWithUrlAndPrices(
            prices: [30, 50],
            attrs: [
                'notify_price' => null,
                'notify_percent' => 10.0,
            ]);

        $this->assertFalse($product->shouldNotifyOnPrice(new Price(['price' => 30.0])));
        $this->assertFalse($product->shouldNotifyOnPrice(new Price(['price' => 27.01])));
        $this->assertTrue($product->shouldNotifyOnPrice(new Price(['price' => 27])));
        $this->assertTrue($product->shouldNotifyOnPrice(new Price(['price' => 5])));
    }

    public function test_title_mutator_truncates_long_strings()
    {
        $shortTitle = 'Short Product Title';
        $product = Product::factory()->createOne(['title' => $shortTitle]);
        $this->assertEquals($shortTitle, $product->title);

        // String exactly 1024 characters should be truncated
        $longTitle = str_repeat('a', 1024);
        $product = Product::factory()->createOne(['title' => $longTitle]);
        $this->assertLessThan(1024, strlen($product->title));
        $this->assertStringEndsWith('...', $product->title);

        // String over 1024 characters should be truncated
        $veryLongTitle = str_repeat('b', 2000);
        $product = Product::factory()->createOne(['title' => $veryLongTitle]);
        $this->assertLessThan(1024, strlen($product->title));
        $this->assertStringEndsWith('...', $product->title);
    }

    public function test_title_mutator_strips_trailing_site_name_noise()
    {
        $product = Product::factory()->createOne([
            'title' => 'DAREU A950GM Wireless Gaming Mouse (Black): Mice: Amazon.com.au',
        ]);

        $this->assertEquals('DAREU A950GM Wireless Gaming Mouse (Black): Mice', $product->title);
        $this->assertDatabaseHas('products', [
            'id' => $product->getKey(),
            'title' => 'DAREU A950GM Wireless Gaming Mouse (Black): Mice',
        ]);
    }

    public function test_title_mutator_keeps_titles_without_site_name_noise()
    {
        $product = Product::factory()->createOne([
            'title' => 'Dyson V15 Detect | 2024 Model',
        ]);

        $this->assertEquals('Dyson V15 Detect | 2024 Model', $product->title);
    }

    public function test_image_mutator_sets_null_for_long_strings()
    {
        $shortImage = 'https://example.com/image.jpg';
        $product = Product::factory()->createOne(['image' => $shortImage]);
        $this->assertEquals($shortImage, $product->image);

        // String exactly 1024 characters should be set to null
        $longImage = 'https://example.com/'.str_repeat('a', 1004);
        $product = Product::factory()->createOne(['image' => $longImage]);
        $this->assertNull($product->image);

        // String over 1024 characters should be set to null
        $veryLongImage = 'https://example.com/'.str_repeat('b', 2000);
        $product = Product::factory()->createOne(['image' => $veryLongImage]);
        $this->assertNull($product->image);

        // Null value should remain null
        $product = Product::factory()->createOne(['image' => null]);
        $this->assertNull($product->image);
    }

    public function test_build_price_cache_includes_availability()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = $this->createOneProductWithUrlAndPrices(prices: [10, 20, 30]);

        $priceCache = $product->buildPriceCache();
        $first = $priceCache->first();

        $this->assertArrayHasKey('availability', $first);
        $this->assertNull($first['availability']);
    }

    public function test_build_price_cache_includes_unavailable_url_without_price_history()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = $this->createOneProductWithUrlAndPrices(prices: [50, 60, 70]);

        Url::factory()->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example-oos.com',
            'availability' => StockStatus::OutOfStock,
        ]);

        $priceCache = $product->buildPriceCache();
        $unavailableItem = collect($priceCache)->firstWhere('availability', StockStatus::OutOfStock->value);

        $this->assertNotNull($unavailableItem);
        $this->assertSame(0, $unavailableItem['price']);
        $this->assertSame([], $unavailableItem['history']);
    }

    public function test_build_price_cache_sorts_in_stock_before_unavailable()
    {
        Carbon::setTestNow(Carbon::create(2025, 1, 10));
        $product = $this->createOneProductWithUrlAndPrices(prices: [50, 60, 70]);

        // Create a second URL that is out of stock with a lower price.
        Url::factory()->withPrices([5, 10, 15])->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example-oos.com',
            'availability' => StockStatus::OutOfStock,
        ]);

        $priceCache = $product->buildPriceCache();

        // The in-stock URL (higher price) should come first.
        $this->assertNull($priceCache->first()['availability']);
        $this->assertSame(StockStatus::OutOfStock->value, $priceCache->last()['availability']);
    }

    public function test_get_price_cache_sorts_in_stock_before_unavailable()
    {
        $product = Product::factory()->createOne([
            'price_cache' => [
                ['price' => 5, 'history' => [], 'availability' => 'OutOfStock'],
                ['price' => 20, 'history' => [], 'availability' => null],
                ['price' => 10, 'history' => [], 'availability' => null],
            ],
        ]);

        $priceCache = $product->getPriceCache();

        // In-stock items sorted by price first, then OOS items.
        $this->assertFalse($priceCache->get(0)->isUnavailable());
        $this->assertEquals(10.0, $priceCache->get(0)->getPrice());
        $this->assertFalse($priceCache->get(1)->isUnavailable());
        $this->assertEquals(20.0, $priceCache->get(1)->getPrice());
        $this->assertTrue($priceCache->get(2)->isUnavailable());
        $this->assertEquals(5.0, $priceCache->get(2)->getPrice());
    }

    public function test_update_price_cache_ignores_unavailable_urls_when_setting_current_price()
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [50, 60, 70]);

        Url::factory()->createOne([
            'product_id' => $product->getKey(),
            'url' => 'https://example-oos.com',
            'availability' => StockStatus::OutOfStock,
        ]);

        $product->updatePriceCache();

        $this->assertSame(70.0, $product->fresh()->current_price);
    }

    public function test_unavailable_price_cache_item_does_not_match_notifications_without_price()
    {
        $product = Product::factory()->createOne([
            'notify_price' => 100.0,
            'price_cache' => [
                ['price' => 0, 'history' => [], 'availability' => 'out_of_stock'],
            ],
        ]);

        $priceCacheItem = $product->getPriceCache()->first();

        $this->assertTrue($priceCacheItem->isUnavailable());
        $this->assertFalse($priceCacheItem->matchesNotification($product));
        $this->assertFalse($priceCacheItem->hasVisiblePrice());
    }

    protected function createOneProductWithUrlAndPrices(string $url = self::DEFAULT_URL, array $prices = [10, 15, 20], array $attrs = []): Product
    {
        return Product::factory()
            ->addUrlWithPrices($url, $prices)
            ->createOne($attrs);
    }

    public function test_price_history_keeps_the_last_price_of_each_day(): void
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [40]);
        $url = $product->urls->first();
        $this->travelTo(now()->setTime(22, 0));
        $url->prices()->update(['created_at' => now()->subDays(2)]);

        // A drop in the morning, then a rise in the evening: the day ends at $70.
        $url->prices()->create(['price' => 50, 'unit_price' => 50, 'store_id' => $url->store_id, 'created_at' => now()->setTime(8, 0)]);
        $url->prices()->create(['price' => 70, 'unit_price' => 70, 'store_id' => $url->store_id, 'created_at' => now()->setTime(20, 0)]);

        $history = $product->fresh()->getPriceHistory();

        $this->assertEquals(70, $history[$url->id]->get(now()->toDateString()));
    }

    /**
     * Some stores send titles with HTML entities. Titles saved before the
     * cleaner decoded them still read as plain text.
     */
    /**
     * The setter decodes a new title once. The getter does not decode it again,
     * so text that looks like an entity stays as it was saved.
     */
    public function test_a_title_is_decoded_once(): void
    {
        $product = Product::factory()->create(['title' => 'HTML &amp;amp; guide']);

        $this->assertSame('HTML &amp; guide', $product->fresh()->title);
    }

    public function test_the_migration_decodes_titles_saved_before_the_setter_decoded_them(): void
    {
        $product = Product::factory()->create();
        DB::table('products')->where('id', $product->id)->update(['title' => 'Salt &amp; Pepper &#039;Mill&#039;']);

        (require database_path('migrations/2026_11_30_120000_decode_product_titles.php'))->up();

        $this->assertSame("Salt & Pepper 'Mill'", $product->fresh()->title);
    }

    /**
     * A price saved without a unit price is its own unit price, also when
     * currency conversion is off.
     */
    public function test_the_unit_price_history_uses_the_price_when_the_unit_price_is_missing(): void
    {
        $product = $this->createOneProductWithUrlAndPrices(prices: [40, 30]);
        $url = $product->urls->first();
        $newest = $url->prices()->latest('id')->first();
        DB::table('prices')->where('id', $newest->id)->update(['unit_price' => null]);

        $history = $product->getPriceHistory('unit_price', convert: false)->get($url->id);

        $this->assertSame(30.0, (float) $history->last());
    }
}
