<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Filament\Resources\ApiKeyResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use App\Filament\Resources\TagResource;
use App\Filament\Resources\UserResource;
use App\Models\Product;
use App\Models\ProductSource;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * On a phone, the header actions of a form page sit in a bar at the bottom of
 * the screen. The bar holds the submit button and a "More" menu with the other
 * actions. On a desktop the header shows the actions as before.
 */
class PhoneFormBarTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: Closure(User): string, 1: string, 2: bool}>
     */
    public static function formPages(): array
    {
        return [
            'edit product' => [fn (User $user): string => ProductResource::getUrl('edit', ['record' => Product::factory()->create(['user_id' => $user->id])]), 'Save changes', true],
            'create product' => [fn (): string => ProductResource::getUrl('create'), 'Create', false],
            'edit store' => [fn (): string => StoreResource::getUrl('edit', ['record' => Store::factory()->create()]), 'Save changes', true],
            'create store' => [fn (): string => StoreResource::getUrl('create'), 'Create', false],
            'edit tag' => [fn (User $user): string => TagResource::getUrl('edit', ['record' => Tag::factory()->create(['user_id' => $user->id])]), 'Save changes', true],
            'create tag' => [fn (): string => TagResource::getUrl('create'), 'Create', false],
            'edit user' => [fn (): string => UserResource::getUrl('edit', ['record' => User::factory()->create()]), 'Save changes', true],
            'create user' => [fn (): string => UserResource::getUrl('create'), 'Create', false],
            'edit product source' => [fn (User $user): string => ProductSourceResource::getUrl('edit', ['record' => ProductSource::factory()->create(['user_id' => $user->id])]), 'Save changes', true],
            'create product source' => [fn (): string => ProductSourceResource::getUrl('create'), 'Create', false],
            'create API key' => [fn (): string => ApiKeyResource::getUrl('create'), 'Create', false],
            'settings' => [fn (): string => AppSettingsPage::getUrl(), 'Save changes', false],
        ];
    }

    /**
     * @param  Closure(User): string  $url
     */
    #[DataProvider('formPages')]
    public function test_the_phone_bar_holds_the_submit_button_and_a_more_menu(Closure $url, string $submitLabel, bool $hasMenu): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $html = $this->get($url($admin))->assertOk()->getContent();

        $document = new DOMDocument;
        @$document->loadHTML($html);
        $submit = (new DOMXPath($document))
            ->query('//button[@type="submit"][contains(concat(" ", @class, " "), " pb-phone-only ")]')
            ->item(0);

        $this->assertInstanceOf(DOMElement::class, $submit, 'The header has a phone-only submit button.');
        $this->assertSame('form', $submit->getAttribute('form'));
        $this->assertStringContainsString($submitLabel, $html);

        if ($hasMenu) {
            $this->assertStringContainsString('pb-phone-menu', $html);
            $this->assertStringContainsString('pb-desktop-only', $html);
        }
    }

    public function test_the_phone_submit_button_has_no_second_keyboard_shortcut(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $html = $this->get(TagResource::getUrl('edit', ['record' => Tag::factory()->create(['user_id' => $admin->id])]))->getContent();

        // The form footer keeps Ctrl+S. A second binding would submit the form twice.
        $this->assertSame(1, substr_count($html, 'mod-s'));
    }

    public function test_the_edit_product_heading_is_clamped_and_keeps_the_full_title_on_hover(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::factory()->create(['user_id' => $user->id, 'title' => ViewProductHeadingTest::LONG_TITLE]);

        $this->get(ProductResource::getUrl('edit', ['record' => $product]))
            ->assertOk()
            ->assertSee('line-clamp-2', false)
            ->assertSee('title="'.e(ViewProductHeadingTest::LONG_TITLE).'"', false);
    }
}
