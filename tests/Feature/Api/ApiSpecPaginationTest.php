<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The generated Scramble spec is the contract API clients build against: the CLI's
 * list commands are generated from it, and a list endpoint whose spec omits its
 * paging parameters gets clients that cannot page. These tests pin the paging
 * half of the products and stores contracts.
 */
class ApiSpecPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $token = $this->user->createToken('test-token')->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);

        // Outside a local environment the docs routes are gated by the app's own
        // viewApiDocs gate: a logged-in user. The spec tests browse the docs the
        // same way a signed-in maintainer does.
        $this->actingAs($this->user);
    }

    public function test_products_endpoint_declares_page_and_per_page(): void
    {
        $parameters = $this->specQueryParameters('/products');

        $this->assertDeclaresIntegerParameter($parameters, 'page', '/products');
        $this->assertDeclaresIntegerParameter($parameters, 'per_page', '/products');
        $this->assertStringContainsString('100', (string) ($parameters['per_page']['description'] ?? ''), 'per_page must document its 100 maximum');
    }

    public function test_stores_endpoint_declares_page_and_per_page(): void
    {
        $parameters = $this->specQueryParameters('/stores');

        $this->assertDeclaresIntegerParameter($parameters, 'page', '/stores');
        $this->assertDeclaresIntegerParameter($parameters, 'per_page', '/stores');
        $this->assertStringNotContainsString('100', (string) ($parameters['per_page']['description'] ?? ''), 'stores enforces no per_page maximum, so none may be documented');
    }

    /**
     * The default page size is not an annotation detail: a client that never sends
     * per_page gets 25 rows, and a second page exists past that.
     */
    public function test_products_list_defaults_to_25_per_page(): void
    {
        Product::factory()->count(26)->create(['user_id' => $this->user->id]);

        $this->getJson('/api/products')
            ->assertSuccessful()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_stores_list_defaults_to_25_per_page(): void
    {
        Store::query()->delete();
        Store::factory()->count(26)->create(['user_id' => $this->user->id]);

        $this->getJson('/api/stores')
            ->assertSuccessful()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.last_page', 2);
    }

    /**
     * The query parameters of a GET path in the exported spec, keyed by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private function specQueryParameters(string $path): array
    {
        $document = $this->getJson('/docs/api.json')->assertOk()->json();

        $operation = $document['paths'][$path]['get'] ?? null;
        $this->assertIsArray($operation, "The spec declares no GET {$path} operation");

        return collect($operation['parameters'] ?? [])
            ->filter(fn (array $parameter): bool => ($parameter['in'] ?? null) === 'query')
            ->keyBy('name')
            ->all();
    }

    /**
     * A list endpoint's paging parameters are plain integers.
     *
     * @param  array<string, array<string, mixed>>  $parameters
     */
    private function assertDeclaresIntegerParameter(array $parameters, string $name, string $path): void
    {
        $parameter = $parameters[$name] ?? null;

        $this->assertNotNull($parameter, "GET {$path} does not declare a {$name} parameter");
        $this->assertSame('integer', $parameter['schema']['type'] ?? null);
    }
}
