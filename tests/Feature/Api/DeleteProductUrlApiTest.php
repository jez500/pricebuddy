<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DeleteProductUrlApiTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_delete_removes_the_link_and_its_recorded_prices(): void
    {
        $url = Url::factory()->withPrices([100])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/pricey',
        ]);
        $priceId = $url->prices()->firstOrFail()->id;
        $urlId = $url->id;

        $this->deleteJson("/api/products/{$this->product->id}/urls/{$urlId}")
            ->assertNoContent();

        // The link is gone, along with its recorded prices, via the model's
        // delete path — the same one the web UI's delete uses.
        $this->assertDatabaseMissing('urls', ['id' => $urlId]);
        $this->assertDatabaseMissing('prices', ['id' => $priceId]);

        // The product's price cache no longer carries the deleted link's price.
        $this->assertSame(
            0,
            collect($this->product->refresh()->price_cache ?? [])
                ->where('url_id', $urlId)
                ->count()
        );
    }

    public function test_delete_refreshes_the_insights_cache(): void
    {
        $cheap = Url::factory()->withPrices([10])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/cheap',
        ]);
        Url::factory()->withPrices([20])->create([
            'product_id' => $this->product->id,
            'url' => 'https://example.com/dear',
        ]);
        $this->product->refresh()->updatePriceCache();
        $this->product->updateInsightsCache();
        $before = $this->product->refresh()->insights_cache;

        $this->deleteJson("/api/products/{$this->product->id}/urls/{$cheap->id}")
            ->assertNoContent();

        $product = $this->product->refresh();
        $this->assertNotEquals($before, $product->insights_cache);
        $this->assertEquals($product->buildInsightsCache(), $product->insights_cache);
    }

    public function test_cannot_delete_from_another_users_product(): void
    {
        $other = Product::factory()->create();
        $url = Url::factory()->create(['product_id' => $other->id, 'url' => 'https://example.com/other']);

        $this->deleteJson("/api/products/{$other->id}/urls/{$url->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('urls', ['id' => $url->id]);
    }

    public function test_cannot_delete_a_url_of_another_product(): void
    {
        $otherProduct = Product::factory()->create(['user_id' => $this->user->id]);
        $url = Url::factory()->create([
            'product_id' => $otherProduct->id,
            'url' => 'https://example.com/elsewhere',
        ]);

        $this->deleteJson("/api/products/{$this->product->id}/urls/{$url->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('urls', ['id' => $url->id]);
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

        $this->deleteJson("/api/products/{$this->product->id}/urls/{$url->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('urls', ['id' => $url->id]);
    }

    public function test_delete_endpoint_is_declared_in_the_api_spec(): void
    {
        // The docs routes are gated by the viewApiDocs gate: a signed-in user.
        $this->actingAs($this->user);

        $document = $this->getJson('/docs/api.json')->assertOk()->json();
        $operation = $document['paths']['/products/{id}/urls/{urlId}']['delete'] ?? null;

        $this->assertIsArray($operation, 'The spec declares no DELETE /products/{id}/urls/{urlId} operation');
        $this->assertStringContainsString(
            'price',
            (string) ($operation['description'] ?? ''),
            'The spec must warn that deleting a listing deletes its recorded prices'
        );
    }
}
