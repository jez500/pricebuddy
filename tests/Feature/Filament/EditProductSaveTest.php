<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The URLs tab embeds a table with its own modal forms inside the edit form.
 * The first nested </form> closes the edit form early in the browser, so the
 * Save button must point at the edit form by its id.
 */
class EditProductSaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_save_button_targets_the_edit_form_by_id(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100, 90])
            ->create(['user_id' => $user->id]);

        $html = (string) $this->get(ProductResource::getUrl('edit', ['record' => $product]))
            ->assertOk()
            ->getContent();

        $start = strrpos(substr($html, 0, (int) strpos($html, 'Save changes')), '<button');
        $button = substr($html, (int) $start, (int) strpos($html, 'Save changes') - (int) $start);

        $this->assertStringContainsString('id="form"', $html);
        $this->assertMatchesRegularExpression('/\sform="form"/', $button);
    }
}
