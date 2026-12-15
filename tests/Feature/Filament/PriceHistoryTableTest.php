<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable;
use App\Models\Price;
use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class PriceHistoryTableTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->product = Product::factory()->for($this->user)
            ->addUrlWithPrices('https://history.example/item', [40, 50, 60])
            ->create(['notify_price' => null, 'notify_percent' => null]);
    }

    public function test_owner_sees_raw_records_and_can_delete_a_single_reading(): void
    {
        $rows = $this->product->prices()->get();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertSuccessful()
            ->assertCanSeeTableRecords($rows)
            ->callTableAction('delete', $rows->first())
            ->assertHasNoTableActionErrors()
            ->assertCanNotSeeTableRecords([$rows->first()]);

        $this->assertSame(2, $this->product->prices()->count());
        $this->assertDatabaseHas('urls', ['id' => $rows->first()->url_id]);
    }

    public function test_bulk_confirmation_cannot_be_changed_by_a_later_selection(): void
    {
        $rows = $this->product->prices()->reorder('id')->get();
        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->mountTableBulkAction('delete', [$rows[0], $rows[1]])
            ->assertTableBulkActionMounted('delete');
        $new = $this->product->urls()->firstOrFail()->updatePrice(30);
        $component->set('selectedTableRecords', [$new->getKey()])
            ->callMountedTableBulkAction()
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('prices', ['id' => $rows[0]->id]);
        $this->assertDatabaseMissing('prices', ['id' => $rows[1]->id]);
        $this->assertDatabaseHas('prices', ['id' => $rows[2]->id]);
        $this->assertDatabaseHas('prices', ['id' => $new->getKey()]);
    }

    public function test_listing_and_price_filters_drive_bulk_selection(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $rows = $url->prices()->reorder('id')->get();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.listing_id', $url->id)
            ->set('filters.max_price', 50)
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertCanSeeTableRecords([$rows[0], $rows[1]])
            ->assertCanNotSeeTableRecords([$rows[2]])
            ->callTableBulkAction('delete', [$rows[0], $rows[1]])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(1, $this->product->prices()->count());
    }

    public function test_invalid_filters_have_inline_errors_and_keep_the_previous_query(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.range', 'custom')
            ->set('filters.from', '2026-10-03')
            ->set('filters.until', '2026-10-01')
            ->call('applyFilters')
            ->assertHasErrors(['filters.until']);
        $this->assertSame(3, $this->product->prices()->count());
    }

    public function test_the_dates_show_only_for_a_custom_range(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertDontSee('From date')
            ->assertDontSee('Through date')
            ->assertSee('This is slow if you have a large price history.')
            ->set('filters.range', 'custom')
            ->assertSee('From date')
            ->assertSee('Through date');
    }

    /**
     * Without "Only show changes", the change column reads only the prices on the
     * current page, and still compares each one with the price before it.
     */
    public function test_the_change_column_reads_only_the_current_page(): void
    {
        $url = $this->product->urls()->firstOrFail();
        foreach (range(1, 30) as $minutes) {
            $url->prices()->create(['price' => 100 + $minutes, 'unit_price' => 100 + $minutes, 'store_id' => $url->store_id, 'created_at' => now()->addMinutes($minutes)]);
        }

        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id]);
        $changes = $component->instance()->priceChanges();
        $pageIds = collect($component->instance()->getTableRecords()->items())->map(fn (Price $price): int => $price->id)->all();

        // 33 prices, 25 rows per page.
        $this->assertSame(33, $this->product->prices()->count());
        $this->assertEqualsCanonicalizing($pageIds, array_keys($changes));
        $this->assertCount(25, $changes);
        $newest = $url->prices()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
        $this->assertEqualsWithDelta(1.0, $changes[$newest->id], 0.001);
    }

    public function test_a_deleted_applied_listing_filter_can_be_cleared(): void
    {
        $listing = $this->product->urls()->firstOrFail();
        $remaining = Url::factory()->for($this->product)->withPrices([80])->create();
        $foreign = Product::factory()->for(User::factory())->addUrlWithPrices('https://foreign.example/item', [10])->create();
        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.listing_id', $listing->id)
            ->set('filters.max_price', 70)
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertCanSeeTableRecords($listing->prices()->get());
        $listing->delete();

        $component->call('$refresh')
            ->assertSuccessful()
            ->assertSee('No matching price records')
            ->assertCanNotSeeTableRecords($foreign->prices()->get())
            ->call('clearFilters')
            ->assertSuccessful()
            ->assertHasNoErrors()
            ->assertSet('appliedFilters', [])
            ->assertCanSeeTableRecords($remaining->prices()->get())
            ->assertCanNotSeeTableRecords($foreign->prices()->get());
    }

    public function test_an_applied_listing_moved_to_another_product_can_be_cleared(): void
    {
        $listing = $this->product->urls()->firstOrFail();
        $remaining = Url::factory()->for($this->product)->withPrices([80])->create();
        $foreign = Product::factory()->for(User::factory())->addUrlWithPrices('https://foreign.example/item', [10])->create();
        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.listing_id', $listing->id)
            ->set('filters.max_price', 70)
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertCanSeeTableRecords($listing->prices()->get());
        $listing->update(['product_id' => $foreign->id]);

        $component->call('$refresh')
            ->assertSuccessful()
            ->assertSee('No matching price records')
            ->assertCanNotSeeTableRecords($foreign->prices()->get())
            ->call('clearFilters')
            ->assertSuccessful()
            ->assertHasNoErrors()
            ->assertSet('appliedFilters', [])
            ->assertCanSeeTableRecords($remaining->prices()->get())
            ->assertCanNotSeeTableRecords($foreign->prices()->get());
    }

    public function test_raw_records_are_paginated_instead_of_loading_the_whole_history(): void
    {
        $url = $this->product->urls()->firstOrFail();
        Price::withoutEvents(fn () => Price::factory()->count(30)->for($url)->create(['store_id' => $url->store_id]));

        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id]);

        $this->assertSame(33, $component->instance()->getTableRecords()->total());
        $this->assertCount(25, $component->instance()->getTableRecords());
    }

    public function test_recorded_prices_retain_the_currency_minor_unit_precision(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $url->store->update(['settings' => ['locale_settings' => ['locale' => 'en_US', 'currency' => 'KWD']]]);
        $url->updatePrice(0.125);

        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertSee('KWD')
            ->assertSee('0.125');
    }

    public function test_other_users_cannot_open_the_history_table(): void
    {
        $this->actingAs(User::factory()->create());
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])->assertForbidden();
    }

    public function test_the_product_page_shows_the_history_tab_to_the_owner(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product]))
            ->assertSuccessful()
            ->assertSeeText('History')
            ->assertSeeLivewire(PriceHistoryTable::class);
    }

    public function test_deleting_a_record_tells_the_product_page_to_refresh(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->callTableAction('delete', $this->product->prices()->firstOrFail())
            ->assertDispatched(PriceHistoryTable::UPDATED_EVENT);
    }

    public function test_confirmation_can_be_cancelled_without_deleting_anything(): void
    {
        $row = $this->product->prices()->firstOrFail();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->mountTableAction('delete', $row)
            ->call('unmountTableAction');

        $this->assertSame(3, $this->product->prices()->count());
    }

    public function test_the_browser_cannot_replace_the_sealed_confirmation(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->mountTableAction('delete', $this->product->prices()->firstOrFail())
            ->set('pendingDeletion', 'a different selection');
    }

    public function test_an_invalid_new_selection_cannot_reuse_a_cancelled_confirmation(): void
    {
        $row = $this->product->prices()->firstOrFail();
        $foreign = Product::factory()->addUrlWithPrices('https://other.example/item', [15])->create();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->mountTableAction('delete', $row)
            ->call('unmountTableAction')
            ->mountTableBulkAction('delete', [$foreign->prices()->firstOrFail()])
            ->assertTableBulkActionNotMounted('delete')
            ->assertSet('pendingDeletion', null)
            ->assertSet('pendingDeletionCount', 0);

        $this->assertSame(3, $this->product->prices()->count());
        $this->assertSame(1, $foreign->prices()->count());
    }

    public function test_empty_history_does_not_remove_the_tracking_url(): void
    {
        $rows = $this->product->prices()->get();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->callTableBulkAction('delete', $rows)
            ->assertHasNoTableBulkActionErrors()
            ->assertSee('No matching price records');
        $this->assertSame(1, $this->product->urls()->count());
        $this->assertEquals(0, $this->product->fresh()->current_price);
    }

    public function test_filters_apply_as_they_change_without_the_apply_button(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $rows = $url->prices()->reorder('id')->get();
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.listing_id', $url->id)
            ->set('filters.max_price', 50)
            ->assertHasNoErrors()
            ->assertCanSeeTableRecords([$rows[0], $rows[1]])
            ->assertCanNotSeeTableRecords([$rows[2]])
            ->assertDontSee('Apply filters')
            ->assertSee('Filters apply as you change them.');
    }

    public function test_the_range_shortcut_limits_records_to_recent_days(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $old = $url->prices()->create(['price' => 70, 'unit_price' => 70, 'store_id' => $url->store_id, 'created_at' => now()->subDays(20)]);
        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertCanSeeTableRecords([$old])
            ->set('filters.range', '7d')
            ->assertHasNoErrors()
            ->assertCanNotSeeTableRecords([$old])
            ->assertCanSeeTableRecords($url->prices()->whereKeyNot($old->id)->get());

        $component->set('filters.range', 'all')->assertCanSeeTableRecords([$old]);
    }

    public function test_only_changes_hides_readings_that_repeat_the_previous_price(): void
    {
        $product = Product::factory()->for($this->user)
            ->addUrlWithPrices('https://repeat.example/item', [40, 40, 50])->create();
        $rows = $product->prices()->reorder('id')->get();
        Livewire::test(PriceHistoryTable::class, ['record' => $product->id])
            ->assertCanSeeTableRecords($rows)
            ->set('filters.changes_only', true)
            ->assertCanSeeTableRecords([$rows[0], $rows[2]])
            ->assertCanNotSeeTableRecords([$rows[1]]);
    }

    public function test_the_change_column_compares_with_the_previous_reading(): void
    {
        $rows = $this->product->prices()->reorder('id')->get();
        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id]);
        $changes = $component->instance()->priceChanges();

        $this->assertNull($changes[$rows[0]->id]);
        $this->assertEqualsWithDelta(10.0, $changes[$rows[1]->id], 0.001);
        $this->assertEqualsWithDelta(10.0, $changes[$rows[2]->id], 0.001);
        $component->assertSee('pb-change--up', false);
    }

    /**
     * A listing that moved to another store can change currency, so its first
     * price at the new store has no change.
     */
    public function test_the_change_column_starts_again_when_a_listing_moves_store(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $newStore = Store::factory()->create();
        $moved = $url->prices()->create(['price' => 5, 'unit_price' => 5, 'store_id' => $newStore->id, 'created_at' => now()]);
        $next = $url->prices()->create(['price' => 7, 'unit_price' => 7, 'store_id' => $newStore->id, 'created_at' => now()->addMinute()]);

        $changes = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])->instance()->priceChanges();

        $this->assertNull($changes[$moved->id]);
        $this->assertEqualsWithDelta(2.0, $changes[$next->id], 0.001);
    }

    /**
     * The setUp readings are on three days. Two readings on one more day go
     * in one group, under that day's heading.
     */
    public function test_rows_are_grouped_by_day(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $day = now()->subDays(10)->setTime(9, 0);
        $url->prices()->create(['price' => 71, 'unit_price' => 71, 'store_id' => $url->store_id, 'created_at' => $day]);
        $url->prices()->create(['price' => 72, 'unit_price' => 72, 'store_id' => $url->store_id, 'created_at' => $day->copy()->addHours(5)]);
        $headings = [now()->subDays(10), now()->subDays(3), now()->subDays(2), now()->subDays(1)];

        $component = Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id]);
        $format = $component->instance()->getTable()->getDefaultDateDisplayFormat();

        $html = $component
            ->assertSet('tableGrouping', 'created_at:asc')
            ->assertSee('Every recorded price')
            ->assertSeeInOrder(array_map(fn ($date): string => $date->translatedFormat($format), array_reverse($headings)))
            ->html();

        // Both readings of the earlier day sit after its heading, and no other heading comes between them.
        $older = $headings[0]->translatedFormat($format);
        $group = substr($html, (int) strpos($html, $older));
        $this->assertMatchesRegularExpression('/\$71\.00/', $group);
        $this->assertMatchesRegularExpression('/\$72\.00/', $group);
        $this->assertStringNotContainsString($headings[1]->translatedFormat($format), $group);
    }

    public function test_suspect_zero_prices_show_a_banner_that_filters_to_them(): void
    {
        $url = $this->product->urls()->firstOrFail();
        $zero = $url->prices()->create(['price' => 0, 'unit_price' => 0, 'store_id' => $url->store_id]);
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.min_price', 5)
            ->assertSee('1 reading of zero or less')
            ->assertSee('Show them')
            ->call('showSuspectPrices')
            ->assertHasNoErrors()
            ->assertSet('filters.max_price', 0)
            ->assertSet('filters.min_price', null)
            ->assertCanSeeTableRecords([$zero])
            ->assertCountTableRecords(1);
    }

    public function test_a_price_filter_needs_no_listing_when_every_listing_uses_one_currency(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.min_price', 1)
            ->assertHasNoErrors()
            ->assertSet('appliedFilters.min_price', 1);
    }

    public function test_a_price_filter_needs_a_listing_when_listings_use_different_currencies(): void
    {
        $eurStore = Store::factory()->create(['settings' => ['locale_settings' => ['locale' => 'de_DE', 'currency' => 'EUR']]]);
        Url::factory()->for($this->product)->for($eurStore)->create();

        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->set('filters.min_price', 1)
            ->assertHasErrors(['filters.listing_id']);
    }

    public function test_no_banner_without_suspect_prices(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertDontSee('of zero or less');
    }

    /**
     * A product whose history has one unusual low day (40 among prices near 100).
     */
    private function productWithUnusualLow(): Product
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);

        return Product::factory()->for($this->user)
            ->addUrlWithPrices('https://unusual.example/item', $prices)
            ->create(['notify_price' => null, 'notify_percent' => null])
            ->fresh();
    }

    public function test_the_unusual_toggle_shows_only_when_there_are_unusual_prices(): void
    {
        Livewire::test(PriceHistoryTable::class, ['record' => $this->product->id])
            ->assertDontSee('Unusual prices only');

        Livewire::test(PriceHistoryTable::class, ['record' => $this->productWithUnusualLow()->id])
            ->assertSee('Unusual prices only')
            ->assertSee('Prices far from the usual range for a day or two.');
    }

    public function test_the_unusual_toggle_shows_only_the_unusual_prices(): void
    {
        $product = $this->productWithUnusualLow();
        $unusual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', 40)->firstOrFail();
        $usual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', '>', 90)->first();

        Livewire::test(PriceHistoryTable::class, ['record' => $product->id])
            ->set('filters.unusual_only', true)
            ->assertCanSeeTableRecords([$unusual])
            ->assertCanNotSeeTableRecords([$usual]);
    }

    /**
     * Deleting the last unusual price hides the toggle. The filter turns off
     * with it, so the table shows the history again.
     */
    public function test_deleting_the_last_unusual_price_turns_the_filter_off(): void
    {
        $product = $this->productWithUnusualLow();
        $unusual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', 40)->firstOrFail();
        $usual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', '>', 90)->latest('created_at')->first();

        Livewire::test(PriceHistoryTable::class, ['record' => $product->id])
            ->set('filters.unusual_only', true)
            ->callTableAction('delete', $unusual)
            ->assertHasNoTableActionErrors()
            ->assertSet('onlyUnusual', false)
            ->assertSet('filters.unusual_only', false)
            ->assertDontSee('Unusual prices only')
            ->assertCanSeeTableRecords([$usual]);
    }

    /**
     * The verdict and the product cards link to ?tab=history&unusual=1.
     */
    public function test_a_deep_link_turns_the_unusual_filter_on(): void
    {
        $product = $this->productWithUnusualLow();
        $unusual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', 40)->firstOrFail();
        $usual = Price::query()->whereIn('url_id', $product->urls()->select('id'))->where('price', '>', 90)->first();

        Livewire::test(PriceHistoryTable::class, ['record' => $product->id, 'unusualOnly' => true])
            ->assertSet('filters.unusual_only', true)
            ->assertCanSeeTableRecords([$unusual])
            ->assertCanNotSeeTableRecords([$usual]);
    }

    public function test_the_product_page_passes_the_deep_link_to_the_table(): void
    {
        $product = $this->productWithUnusualLow();

        $html = (string) $this->get(ProductResource::getUrl('view', ['record' => $product]).'?tab=history&unusual=1')
            ->assertOk()
            ->getContent();

        // The table loads lazily. Its mount arguments are in the base64 lazy-load payload.
        preg_match_all('/__lazyLoad\(&#039;([^&]+)&#039;\)/', $html, $matches);
        $payloads = implode(' ', array_map(fn (string $encoded): string => (string) base64_decode($encoded), $matches[1]));

        $this->assertStringContainsString('"unusualOnly":true', $payloads);
    }
}
