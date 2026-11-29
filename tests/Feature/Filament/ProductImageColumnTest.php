<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductImageColumnTest extends TestCase
{
    use RefreshDatabase;

    public static function imageUrls(): array
    {
        return [
            'plain url' => ['https://example.com/image.jpg', 'https://example.com/image.jpg'],
            'non ascii' => ['https://example.com/Pokémon™ image.jpg', 'https://example.com/Pokémon™ image.jpg'],
            'space inside' => ['https://example.com/my image.jpg', 'https://example.com/my image.jpg'],
            'trailing newline' => ["https://example.com/image.jpg\n", 'https://example.com/image.jpg'],
            'leading and trailing whitespace' => ["  https://example.com/image.jpg \r\n", 'https://example.com/image.jpg'],
            'tab inside' => ["https://example.com/my\timage.jpg", 'https://example.com/myimage.jpg'],
            'zero width space inside' => ["https://example.com/ima\u{200B}ge.jpg", 'https://example.com/image.jpg'],
        ];
    }

    #[DataProvider('imageUrls')]
    public function test_product_list_renders_an_external_image_url(string $image, string $expected): void
    {
        User::query()->delete();
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::factory()->create(['user_id' => $user->id, 'image' => $image]);

        $this->assertSame($expected, $product->primary_image);

        Livewire::test(ListProducts::class)->assertCanSeeTableRecords([$product]);
    }

    public function test_primary_image_falls_back_to_the_placeholder_when_nothing_printable_is_left(): void
    {
        $placeholder = asset('/images/placeholder.png');

        $this->assertSame($placeholder, Product::factory()->make(['image' => null])->primary_image);
        $this->assertSame($placeholder, Product::factory()->make(['image' => ''])->primary_image);
        $this->assertSame($placeholder, Product::factory()->make(['image' => " \n\t\u{200B}"])->primary_image);
        $this->assertSame($placeholder, Product::factory()->make(['image' => "\u{200B} \u{200B}"])->primary_image);
        $this->assertSame($placeholder, Product::factory()->make(['image' => "https://example.com/\xFF.jpg"])->primary_image);
    }
}
