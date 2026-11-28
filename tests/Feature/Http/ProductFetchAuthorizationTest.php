<?php

namespace Tests\Feature\Http;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductFetchAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    public function test_guest_cannot_fetch_product_prices(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['user_id' => $user->id]);

        $this->post(route('filament.admin.resources.products.fetch', $product))
            ->assertRedirect(route('filament.admin.auth.login'));

        Http::assertNothingSent();
    }

    public function test_user_cannot_fetch_another_users_product(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $product = Product::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($attacker)
            ->post(route('filament.admin.resources.products.fetch', $product))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_owner_can_fetch_their_product(): void
    {
        $owner = User::factory()->create();
        $product = Product::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->from('/admin/products/'.$product->id)
            ->post(route('filament.admin.resources.products.fetch', $product))
            ->assertRedirect('/admin/products/'.$product->id);
    }
}
