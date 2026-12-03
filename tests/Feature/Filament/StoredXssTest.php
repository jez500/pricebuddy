<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource\Widgets\UrlsTableWidget;
use App\Filament\Resources\StoreResource;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Values that any user can set must not run as HTML in another user's browser
 * (GHSA-vj54-ffm6-p9mc).
 */
class StoredXssTest extends TestCase
{
    use RefreshDatabase;

    protected const string PAYLOAD = '<img src=x onerror=alert(document.domain)>';

    public function test_the_store_list_escapes_a_domain_that_another_user_saved(): void
    {
        Store::factory()->create([
            'name' => 'XSS Test Store',
            'domains' => [['domain' => self::PAYLOAD]],
            'user_id' => User::factory()->create()->id,
        ]);

        $this->actingAs(User::factory()->create());

        $this->get(StoreResource::getUrl('index'))
            ->assertOk()
            ->assertSee('XSS Test Store')
            ->assertDontSee(self::PAYLOAD, false)
            ->assertSee(e(self::PAYLOAD), false);
    }

    public function test_the_product_urls_table_escapes_the_url(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $url = 'https://example.com/item?q="><img src=x onerror=alert(1)>';
        $product = Product::factory()->addUrlWithPrices($url, [10])->create(['user_id' => $user->id]);

        Livewire::test(UrlsTableWidget::class, ['record' => $product->fresh()])
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('href="'.e($url).'"', false);
    }
}
