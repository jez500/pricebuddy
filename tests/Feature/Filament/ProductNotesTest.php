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
 * A product keeps rich-text notes, for example compatibility details (issue #233).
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

    public function test_the_edit_form_saves_rich_text_notes(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['notes' => '<p>Fits the <strong>2024</strong> model.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('<p>Fits the <strong>2024</strong> model.</p>', $product->fresh()->notes);
    }

    public function test_notes_stay_when_the_product_is_archived(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id, 'notes' => 'Keep me']);

        $product->update(['status' => Statuses::Archived]);

        $this->assertSame('Keep me', $product->fresh()->notes);
    }

    /**
     * The details card links to the notes. The modal shows them as sanitised HTML.
     */
    public function test_the_details_card_opens_the_notes_in_a_modal(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100, 90])
            ->create([
                'user_id' => $this->user->id,
                'notes' => '<p>Fits <strong>2024</strong> model</p><script>alert("x")</script>',
            ]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('View notes')
            ->assertSee('<strong>2024</strong>', false)
            ->assertDontSee('<script>alert("x")</script>', false);
    }

    public function test_the_details_card_has_no_notes_link_without_notes(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100, 90])
            ->create(['user_id' => $this->user->id, 'notes' => null]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertDontSee('View notes');
    }
}
