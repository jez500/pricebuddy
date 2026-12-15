<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\LogMessageResource\Pages\ListLogMessages;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\ProductSourceResource\Pages\ListProductSources;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Filament\Resources\TagResource\Pages\ListTags;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Product;
use App\Models\ProductSource;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\Layout\Component as LayoutComponent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

/**
 * Every list table follows the products table: a column header, and one
 * "Actions" menu at the end of each row.
 */
class ListTablesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@example.com']);
        $this->actingAs($this->admin);

        $store = Store::factory()->create([
            'name' => 'Example Store',
            'domains' => [['domain' => 'example.com'], ['domain' => 'www.example.com']],
        ]);
        Tag::factory()->create(['name' => 'Kitchen', 'user_id' => $this->admin->id]);
        // Filament hides the column header of an empty table.
        Product::factory()->addUrlWithPrices('https://example.com/item', [120.0, 100.0])->create(['user_id' => $this->admin->id]);
        ProductSource::factory()->create(['name' => 'Example search', 'store_id' => $store->id, 'user_id' => $this->admin->id]);
        LogMessage::query()->create([
            'level_name' => 'ERROR',
            'level' => 400,
            'message' => 'Scrape failed',
            'logged_at' => now(),
            'context' => ['url' => 'https://example.com/item'],
            'extra' => [],
        ]);
    }

    /**
     * @return array<string, array{class-string, array<int, string>, array<int, string>}>
     */
    public static function tables(): array
    {
        return [
            'products' => [ListProducts::class, ['Product', 'Verdict', 'Best price'], ['buy', 'fetch', 'edit', 'delete']],
            'stores' => [ListStores::class, ['Name', 'Products', 'Currency', 'Scraper'], ['visit', 'edit', 'delete']],
            'tags' => [ListTags::class, ['Name', 'Products', 'Sort order'], ['products', 'edit', 'delete']],
            'product sources' => [ListProductSources::class, ['Name', 'Store', 'Status', 'Owner'], ['search', 'edit', 'delete']],
            'users' => [ListUsers::class, ['Name', 'Email', 'Role'], ['edit', 'delete']],
            'log messages' => [ListLogMessages::class, ['Level', 'Message', 'Logged at'], ['view', 'open_url', 'delete']],
        ];
    }

    /**
     * @param  class-string  $page
     * @param  array<int, string>  $headers
     * @param  array<int, string>  $actions
     */
    #[DataProvider('tables')]
    public function test_the_table_has_a_column_header(string $page, array $headers, array $actions): void
    {
        $table = Livewire::test($page)->instance()->getTable();

        // A layout component, such as Split, hides the column header.
        foreach ($table->getColumnsLayout() as $component) {
            $this->assertNotInstanceOf(LayoutComponent::class, $component);
        }

        preg_match_all('/<th\b[^>]*class="[^"]*\bfi-ta-header-cell\b[^"]*"[^>]*>(.*?)<\/th>/s', Livewire::test($page)->html(), $matches);
        $labels = array_map(fn (string $cell): string => trim(html_entity_decode(strip_tags($cell))), $matches[1]);

        $this->assertSame($headers, array_values(array_intersect($labels, $headers)));
    }

    /**
     * @param  class-string  $page
     * @param  array<int, string>  $headers
     * @param  array<int, string>  $actions
     */
    #[DataProvider('tables')]
    public function test_row_actions_sit_in_one_menu(string $page, array $headers, array $actions): void
    {
        $rowActions = array_values(Livewire::test($page)->instance()->getTable()->getActions());

        $this->assertCount(1, $rowActions);
        $this->assertInstanceOf(ActionGroup::class, $rowActions[0]);
        $this->assertSame('heroicon-m-ellipsis-horizontal', $rowActions[0]->getIcon());
        $this->assertSame(
            $actions,
            array_values(array_map(fn ($action): string => $action->getName(), $rowActions[0]->getActions())),
        );
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function mainColumns(): array
    {
        return [
            'stores' => [ListStores::class, 'name'],
            'tags' => [ListTags::class, 'name'],
            'product sources' => [ListProductSources::class, 'name'],
            'users' => [ListUsers::class, 'name'],
            'log messages' => [ListLogMessages::class, 'message'],
        ];
    }

    /**
     * Filament cells do not wrap by default. A long name in the main column would
     * push the other columns and the Actions menu off a phone screen.
     *
     * @param  class-string  $page
     */
    #[DataProvider('mainColumns')]
    public function test_the_main_column_wraps(string $page, string $column): void
    {
        $this->assertTrue(Livewire::test($page)->instance()->getTable()->getColumn($column)->canWrap());
    }

    public function test_the_visit_action_opens_the_first_store_domain(): void
    {
        $store = Store::query()->where('name', 'Example Store')->firstOrFail();

        Livewire::test(ListStores::class)
            ->assertTableActionHasUrl('visit', 'https://example.com', $store)
            ->assertTableActionShouldOpenUrlInNewTab('visit', $store);
    }

    public function test_the_tag_products_action_filters_the_products_list(): void
    {
        $tag = Tag::query()->where('name', 'Kitchen')->firstOrFail();

        Livewire::test(ListTags::class)
            ->assertTableActionHasUrl('products', ProductResource::getUrl('index', ['filters' => ['tags' => ['values' => [$tag->id]]]]), $tag);
    }

    public function test_the_log_url_action_hides_without_a_url(): void
    {
        // The app can write its own log rows during setup, so find the row by its message.
        $withUrl = LogMessage::query()->where('message', 'Scrape failed')->firstOrFail();
        $withoutUrl = LogMessage::query()->create([
            'level_name' => 'INFO', 'level' => 200, 'message' => 'No URL', 'logged_at' => now(), 'context' => [], 'extra' => [],
        ]);

        Livewire::test(ListLogMessages::class)
            ->assertTableActionVisible('open_url', $withUrl)
            ->assertTableActionHasUrl('open_url', 'https://example.com/item', $withUrl)
            ->assertTableActionHidden('open_url', $withoutUrl);
    }

    public function test_an_admin_cannot_delete_themself_from_the_users_table(): void
    {
        $other = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $this->admin)
            ->assertTableActionVisible('delete', $other);
    }
}
