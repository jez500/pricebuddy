<?php

namespace Tests\Feature\Filament;

use App\Enums\Statuses;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A product keeps free-text notes, for example compatibility details (issue #233).
 */
class ProductNotesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_the_edit_form_saves_notes(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['notes' => "Fits the 2024 model.\nBuy the twin pack."])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame("Fits the 2024 model.\nBuy the twin pack.", $product->fresh()->notes);
    }

    public function test_notes_stay_when_the_product_is_archived(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id, 'notes' => 'Keep me']);

        $product->update(['status' => Statuses::Archived]);

        $this->assertSame('Keep me', $product->fresh()->notes);
    }

    public function test_the_product_page_shows_the_notes_as_text(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100, 90])
            ->create(['user_id' => $this->user->id, 'notes' => 'Fits <b>2024</b> model']);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('pb-notes-heading', false)
            ->assertSee('Fits &lt;b&gt;2024&lt;/b&gt; model', false);
    }

    public function test_the_product_page_has_no_notes_panel_without_notes(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100, 90])
            ->create(['user_id' => $this->user->id, 'notes' => null]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertDontSee('pb-notes-heading', false);
    }
}
