<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\StoreResource;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Dom\HTMLDocument;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Edit and settings forms use the underlined tabs of the product page, and
 * group their fields in sections, not fieldsets.
 */
class FormLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function assertNewFormLayout(TestResponse $response): void
    {
        $response->assertOk()
            ->assertSee('fi-sc-tabs', false)
            ->assertSee('fi-section', false)
            ->assertDontSee('fi-fieldset', false);

        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\bfi-sc-tabs\b[^"]*\bfi-contained\b/', $response->getContent());
    }

    public function test_product_edit_form(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::factory()->addUrlWithPrices('https://example.com/item', [10])->create(['user_id' => $user->id]);

        $this->assertNewFormLayout($this->get(ProductResource::getUrl('edit', ['record' => $product])));
    }

    public function test_store_edit_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $store = Store::factory()->create();

        $this->assertNewFormLayout($this->get(StoreResource::getUrl('edit', ['record' => $store])));
    }

    public function test_settings_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->assertNewFormLayout($this->get(AppSettingsPage::getUrl()));
    }

    /**
     * Filament 5 draws a hint icon with no colour in the primary colour. Hint
     * icons are help, not actions, so they default to gray.
     */
    public function test_hint_icons_default_to_gray(): void
    {
        $this->assertSame('gray', TextInput::make('name')->hintIcon('heroicon-o-question-mark-circle')->getHintColor());
        $this->assertSame('danger', TextInput::make('name')->hintColor('danger')->getHintColor());
    }

    public function test_settings_form_hint_icons_are_not_primary(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->get(AppSettingsPage::getUrl())->assertOk()->getContent();

        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $hintIcons = $document->querySelectorAll('.fi-fo-field-label-ctn .fi-sc-icon, .fi-fo-field-label-ctn .fi-icon');

        $this->assertGreaterThan(0, $hintIcons->length);

        foreach ($hintIcons as $icon) {
            $this->assertStringNotContainsString('fi-color-primary', $icon->getAttribute('class') ?? '');
        }
    }
}
