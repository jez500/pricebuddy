<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ListProductsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function product(string $verdictKey, array $attributes = []): Product
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/'.uniqid(), [120.0, 100.0])
            ->create(array_merge(['user_id' => $this->user->id, 'paused' => false], $attributes));

        $product->forceFill(['insights_cache' => ['dealScore' => [
            'score' => 5.0, 'verdictKey' => $verdictKey, 'verdict' => ucfirst($verdictKey).' verdict',
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ]]])->saveQuietly();

        return $product->fresh();
    }

    public function test_table_has_the_redesign_columns(): void
    {
        $this->product('great');

        Livewire::test(ListProducts::class)
            ->assertTableColumnExists('product')
            ->assertTableColumnExists('verdict')
            ->assertTableColumnExists('best_price')
            ->assertTableColumnExists('vs_average')
            ->assertTableColumnExists('trend_90')
            ->assertTableColumnExists('stores')
            ->assertTableColumnExists('checked');
    }

    public function test_rows_show_the_verdict_pill_and_open_the_product(): void
    {
        $product = $this->product('great');

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords([$product])
            ->assertSeeHtml('pb-pill pb-pill--great')
            ->assertSee('Great verdict')
            ->assertSeeHtml('href="'.ProductResource::getUrl('view', ['record' => $product]).'"');
    }

    public function test_tabs_filter_the_table_and_show_counts(): void
    {
        $good = $this->product('good');
        $pricey = $this->product('pricey');
        $paused = $this->product('average', ['paused' => true]);

        $component = Livewire::test(ListProducts::class);

        $tabs = $component->instance()->getTabs();
        $this->assertSame(['all', 'good', 'lowest', 'pricey', 'alerts', 'attention', 'paused'], array_keys($tabs));
        $this->assertSame(1, $tabs['good']->getBadge());
        $this->assertSame(3, $tabs['all']->getBadge());

        $component->set('activeTab', 'good')
            ->assertCanSeeTableRecords([$good])
            ->assertCanNotSeeTableRecords([$pricey, $paused]);

        $component->set('activeTab', 'paused')
            ->assertCanSeeTableRecords([$paused])
            ->assertCanNotSeeTableRecords([$good, $pricey]);
    }

    public function test_row_actions_sit_in_one_menu(): void
    {
        $product = $this->product('great');

        Livewire::test(ListProducts::class)
            ->assertTableActionExists('buy')
            ->assertTableActionExists('fetch')
            ->assertTableActionExists('edit')
            ->assertTableActionExists('delete')
            ->assertTableActionHasUrl('buy', $product->getPriceCache()->first()->getUrl(), $product);
    }
}
