<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\ScraperTrait;
use Tests\Traits\VariantTrait;

class UpdateProductUrlApiTest extends TestCase
{
    use RefreshDatabase;
    use ScraperTrait;
    use VariantTrait;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $token = $this->user->createToken('test-token')->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);

        Store::query()->delete();
        Store::factory()->create(['domains' => [['domain' => 'example.com']]]);

        $this->product = Product::factory()->create(['user_id' => $this->user->id]);
    }

    public function test_price_factor_only_update_recalculates_stored_prices(): void
    {
        $url = Url::factory()->withPrices([100])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/pricey',
            'price_factor' => 1,
        ]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", ['price_factor' => 2])
            ->assertOk()
            ->assertJsonPath('data.id', $url->id)
            ->assertJsonPath('data.url', 'https://example.com/pricey')
            ->assertJsonPath('data.price_factor', 2);

        $url->refresh();
        $this->assertSame(2.0, (float) $url->price_factor);
        $this->assertSame('https://example.com/pricey', $url->url);

        // The recorded price row is rescaled, not replaced: no new rows, the stored
        // price keeps its value and the factor's unit price follows the new factor.
        $price = $url->prices()->firstOrFail();
        $this->assertSame(100.0, (float) $price->price);
        $this->assertSame(50.0, (float) $price->unit_price);
        $this->assertSame(2.0, (float) $price->price_factor);
        $this->assertSame(1, $url->prices()->count());
    }

    public function test_url_update_reresolves_the_page_and_keeps_the_factor(): void
    {
        $url = Url::factory()->withPrices([100])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/old',
            'price_factor' => 2,
        ]);
        $this->mockScrape(25, 'Example product');

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", ['url' => 'https://example.com/new'])
            ->assertOk()
            ->assertJsonPath('data.url', 'https://example.com/new')
            ->assertJsonPath('data.price_factor', 2);

        $url->refresh();
        $this->assertSame('https://example.com/new', $url->url);
        $this->assertSame(2.0, (float) $url->price_factor);

        // The new page's price is scraped straight away, recorded at the kept factor.
        $latest = $url->prices()->latest('id')->firstOrFail();
        $this->assertSame(25.0, (float) $latest->price);
        $this->assertSame(12.5, (float) $latest->unit_price);
        $this->assertSame(2.0, (float) $latest->price_factor);
    }

    public function test_failed_url_change_returns_422_and_saves_nothing_even_with_price_factor(): void
    {
        $url = Url::factory()->withPrices([100])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/old',
            'price_factor' => 2,
        ]);
        Http::fake(['*' => Http::response('<html><body>No price here</body></html>')]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", [
            'url' => 'https://example.com/no-price',
            'price_factor' => 5,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url']);

        // Fails closed: neither the URL nor the factor moved, and no price rows changed.
        $url->refresh();
        $this->assertSame('https://example.com/old', $url->url);
        $this->assertSame(2.0, (float) $url->price_factor);
        $price = $url->prices()->firstOrFail();
        $this->assertSame(100.0, (float) $price->price);
        $this->assertSame(50.0, (float) $price->unit_price);
        $this->assertSame(2.0, (float) $price->price_factor);
        $this->assertSame(1, $url->prices()->count());
    }

    public function test_failed_url_change_returns_422_when_the_tracked_variant_is_missing_from_the_new_page(): void
    {
        // The store reads variants, but the new page lists none, so Small is nowhere to be found.
        $this->createVariantStore();
        Http::fake(['*' => Http::response('<html><head><meta property="og:title" content="Shorts"><meta property="og:price:amount" content="40.00"></head><body></body></html>')]);
        $url = Url::factory()->withPrices([100])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/old',
            'variant' => ['values' => ['Small']],
            'price_factor' => 2,
        ]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", [
            'url' => 'https://example.com/trail-shorts',
            'price_factor' => 5,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url']);

        // Fails closed, like any other failed resolve.
        $url->refresh();
        $this->assertSame('https://example.com/old', $url->url);
        $this->assertSame(2.0, (float) $url->price_factor);
        $this->assertSame(1, $url->prices()->count());
    }

    public function test_empty_body_is_rejected(): void
    {
        $url = Url::factory()->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/pricey',
        ]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url', 'price_factor']);

        $this->assertSame('https://example.com/pricey', $url->refresh()->url);
    }

    public function test_cannot_update_another_users_product(): void
    {
        $other = Product::factory()->create();
        $url = Url::factory()->create(['product_id' => $other->id, 'url' => 'https://example.com/other']);

        $this->putJson("/api/products/{$other->id}/urls/{$url->id}", ['price_factor' => 2])
            ->assertNotFound();
    }

    public function test_cannot_update_a_url_of_another_product(): void
    {
        $otherProduct = Product::factory()->create(['user_id' => $this->user->id]);
        $url = Url::factory()->create([
            'product_id' => $otherProduct->id,
            'url' => 'https://example.com/elsewhere',
        ]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", ['price_factor' => 2])
            ->assertNotFound();

        $this->assertSame(1.0, (float) $url->refresh()->price_factor);
    }

    public function test_requires_the_product_update_ability(): void
    {
        $url = Url::factory()->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/pricey',
        ]);

        Auth::forgetGuards();
        $detailOnly = $this->user->createToken('detail-only', ['product:detail'])->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$detailOnly]);

        $this->putJson("/api/products/{$this->product->id}/urls/{$url->id}", ['price_factor' => 2])
            ->assertForbidden();

        $this->assertSame(1.0, (float) $url->refresh()->price_factor);
    }

    public function test_store_include_urls_gains_price_factor(): void
    {
        $store = Store::query()->firstOrFail();
        $url = Url::factory()->create([
            'product_id' => $this->product->id,
            'store_id' => $store->id,
            'url' => 'https://example.com/pricey',
            'price_factor' => 2,
        ]);

        $this->getJson("/api/stores/{$store->id}?include=urls")
            ->assertOk()
            ->assertJsonPath('data.urls.0.id', $url->id)
            ->assertJsonPath('data.urls.0.price_factor', 2);
    }

    public function test_client_config_exposes_products_urls_manage(): void
    {
        $this->getJson('/api/client-config')
            ->assertOk()
            ->assertJsonPath('data.capabilities.products_urls_manage', true);
    }

    public function test_edit_endpoint_is_declared_in_the_api_spec(): void
    {
        // The docs routes are gated by the viewApiDocs gate: a signed-in user.
        $this->actingAs($this->user);

        $document = $this->getJson('/docs/api.json')->assertOk()->json();
        $operation = $document['paths']['/products/{id}/urls/{urlId}']['put'] ?? null;

        $this->assertIsArray($operation, 'The spec declares no PUT /products/{id}/urls/{urlId} operation');
        $this->assertStringContainsString(
            '30',
            (string) ($operation['description'] ?? ''),
            'The spec must warn that a changed URL scrapes the new page, which can take up to 30 seconds'
        );
    }
}
