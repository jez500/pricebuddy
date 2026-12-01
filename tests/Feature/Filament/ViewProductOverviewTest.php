<?php

namespace Tests\Feature\Filament;

use App\Dto\ProductCardDto;
use App\Enums\IntegratedServices;
use App\Enums\StockStatus;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\ProductUrlStats;
use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Services\Helpers\SettingsHelper;
use App\Services\Insights\ProductInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ViewProductOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function product(): Product
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [120.0, 100.0])
            ->create(['user_id' => $this->user->id]);

        return $this->withVerdict($product, 'good');
    }

    /**
     * Set the deal-score verdict. Keep the rest of the insights cache: the
     * Insights tab renders from it.
     */
    private function withVerdict(Product $product, string $verdictKey): Product
    {
        $insights = $product->insights_cache ?? [];
        $insights['dealScore'] = [
            'score' => $verdictKey === 'wait' ? 1.0 : 8.0, 'verdictKey' => $verdictKey, 'verdict' => ucfirst($verdictKey),
            'isAllTimeLow' => false, 'lowConfidence' => false,
        ];
        $product->forceFill(['insights_cache' => $insights])->saveQuietly();

        return $product->fresh();
    }

    private function twoListings(): Product
    {
        return Product::factory()
            ->addUrlWithPrices('https://example.com/cheap', [60.0, 50.0])
            ->addUrlWithPrices('https://example.org/dear', [80.0, 70.0])
            ->create(['user_id' => $this->user->id]);
    }

    public function test_overview_shows_the_verdict_panel_with_a_buy_button(): void
    {
        $product = $this->product();
        $store = $product->getPriceCache()->first()->getStoreName();

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('pb-verdict', false)
            ->assertSee('Good price')
            ->assertSee('Buy now at '.$store)
            ->assertSee('pb-btn-neutral pb-btn-buy', false)
            ->assertSee('href="https://example.com/item"', false)
            ->assertSee('product-price-summary', false);
    }

    public function test_meter_summary_states_the_distance_from_the_average(): void
    {
        $this->assertSame('41% below average', ProductCardDto::meterSummary(21, 35.67));
        $this->assertSame('74% above average', ProductCardDto::meterSummary(62, 35.67));
        $this->assertSame('About average', ProductCardDto::meterSummary(35, 35.67));
        $this->assertNull(ProductCardDto::meterSummary(10, 0));
    }

    public function test_meter_colours_only_the_dot(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))
            ->assertOk()
            ->assertSee('pb-meter__dot pb-meter__dot--good', false);
    }

    /**
     * The panel gives the same reason for the verdict as the dashboard card,
     * so the page and the card never disagree.
     */
    public function test_the_panel_gives_the_card_verdict_reason(): void
    {
        $product = $this->product();
        $reason = ProductCardDto::fromProduct($product)->verdictReason;

        $this->assertNotNull($reason);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSeeInOrder(['pb-verdict__label', $reason], false)
            ->assertDontSee('of days in the last 12 months')
            ->assertDontSee('of the days we tracked')
            ->assertDontSee('pb-meter__summary', false);
    }

    /**
     * Buy is the filled brand button only when the product is good to buy.
     */
    public function test_buy_is_neutral_when_the_verdict_says_wait(): void
    {
        $product = $this->withVerdict(Product::factory()
            ->addUrlWithPrices('https://example.com/item', [100.0, 120.0])
            ->create(['user_id' => $this->user->id]), 'wait');

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('Consider waiting')
            ->assertDontSee('pb-btn-buy', false);
    }

    public function test_one_price_shows_words_in_place_of_the_meter(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [124.0])
            ->create(['user_id' => $this->user->id]);

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('Always $124.00 so far')
            ->assertDontSee('pb-meter__dot', false);
    }

    /**
     * The 12-month low tile flags a low that the meter leaves out, so the
     * tile and the meter do not show two different lows without a word.
     */
    public function test_an_unusual_low_is_flagged_on_the_tile_and_under_the_meter(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => $this->user->id]);

        $historyUrl = e($product->view_url.'?tab=history&unusual=1');

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            // The note sits next to the meter title and links to the unusual prices.
            ->assertSeeInOrder(['Where today', '1 unusual price left out', 'pb-meter'], false)
            ->assertSee('href="'.$historyUrl.'" class="pb-verdict__unusual"', false)
            ->assertDontSee('left out of the range')
            // The tile shows only an icon next to the price. The text is its tooltip.
            ->assertSeeInOrder(['12-month low', '$40.00', 'pb-tile__flag'], false)
            ->assertSee('Unusual reading, left out');
    }

    public function test_tabs_have_tab_semantics_and_open_from_the_url(): void
    {
        $product = $this->product();

        $this->get(ProductResource::getUrl('view', ['record' => $product]).'?tab=insights')
            ->assertOk()
            ->assertSee("tab: 'insights'", false)
            ->assertSee('aria-controls="pb-tab-overview"', false)
            ->assertSee('role="tabpanel"', false)
            ->assertSee("x-bind:aria-selected=\"tab === 'overview' ? 'true' : 'false'\"", false);

        $this->get(ProductResource::getUrl('view', ['record' => $product]).'?tab=bogus')
            ->assertSee("tab: 'overview'", false);
    }

    /**
     * On a phone the header actions sit in a bar at the bottom of the screen.
     * The thumb zone goes to Buy, and the admin actions go in a menu.
     */
    public function test_the_phone_action_bar_leads_with_buy(): void
    {
        $html = $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))->getContent();

        $this->assertMatchesRegularExpression('/href="https:\/\/example\.com\/item"[^>]*pb-phone-only|pb-phone-only[^>]*href="https:\/\/example\.com\/item"/s', $html);
        $this->assertStringContainsString('pb-phone-only pb-phone-menu', $html);
        $this->assertSame(3, substr_count($html, 'pb-desktop-only'));
    }

    public function test_overview_and_insights_name_the_same_store_when_prices_tie(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/a', [60.0, 50.0])
            ->addUrlWithPrices('https://example.org/b', [70.0, 50.0])
            ->create(['user_id' => $this->user->id])
            ->fresh();

        $this->assertSame(
            ProductCardDto::fromProduct($product)->latestPrice?->getStoreName(),
            ProductInsights::build($product)->bestStore,
        );
        $this->assertSame($product->urls()->orderBy('id')->first()->id, $product->getPriceCache()->first()->getUrlId());
    }

    public function test_overview_tabs_are_overview_insights_and_price_history(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))
            ->assertOk()
            ->assertSeeInOrder(['Overview', 'Insights', 'Price history']);
    }

    public function test_where_to_buy_lists_each_listing_with_actions(): void
    {
        $product = $this->product();

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSee('Where to buy')
            ->assertSeeHtml('href="https://example.com/item"')
            ->assertSeeHtml("mountAction('edit'")
            ->assertSeeHtml("mountAction('fetch'")
            ->assertSeeHtml("mountAction('delete'")
            ->assertSeeHtml('pb-where__menu');
    }

    public function test_the_edit_listing_modal_saves_with_a_save_button(): void
    {
        $product = $this->product();

        $widget = Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->mountAction('edit', ['url' => $product->urls()->first()->id])
            ->instance();

        $this->assertSame('Save', $widget->getMountedAction()->getModalSubmitAction()->getLabel());
    }

    public function test_where_to_buy_marks_the_best_value_listing_and_labels_the_mobile_cells(): void
    {
        $product = $this->withVerdict($this->twoListings(), 'good');

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSeeInOrder(['Best value', 'https://example.com/cheap', 'https://example.org/dear'])
            ->assertSeeHtml('pb-btn-buy')
            ->assertSeeHtml('class="is-best"')
            ->assertSeeHtml('pb-where__c-delta" data-label="30 days"');
    }

    /**
     * Mint and the filled Buy mean a good price. When the verdict is not good,
     * the cheapest row is only the cheapest.
     */
    public function test_where_to_buy_marks_only_the_cheapest_when_not_good_to_buy(): void
    {
        $product = $this->withVerdict($this->twoListings(), 'wait');

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSee('Cheapest here')
            ->assertDontSee('Best value')
            ->assertDontSeeHtml('pb-btn-buy')
            ->assertDontSeeHtml('class="is-best"');
    }

    public function test_where_to_buy_does_not_mark_a_single_listing(): void
    {
        Livewire::test(ProductUrlStats::class, ['record' => $this->product()])
            ->assertDontSee('Best value');
    }

    /**
     * Without currency conversion the page cannot rank listings or give a
     * verdict, so it says so and shows each row's currency.
     */
    public function test_mixed_currencies_explain_the_missing_verdict_and_show_the_currency(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);

        foreach (['ZAR' => 'en_ZA', 'USD' => 'en_US'] as $currency => $locale) {
            $store = Store::factory()->create([
                'settings' => ['locale_settings' => ['locale' => $locale, 'currency' => $currency]],
            ]);
            Url::factory()->withPrices([100, 200])->createOne([
                'product_id' => $product->id,
                'store_id' => $store->id,
            ]);
        }
        $product = $product->fresh();

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee('No verdict: mixed currencies');

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSeeHtml('pb-where__currency">ZAR')
            ->assertSeeHtml('pb-where__currency">USD')
            ->assertDontSee('Best value')
            ->assertDontSee('Cheapest here');
    }

    /**
     * An out-of-stock listing in another currency does not block the verdict.
     * Its prices stay out of the numbers, and its row shows its currency.
     */
    public function test_an_out_of_stock_listing_in_another_currency_keeps_the_verdict(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);
        $rows = [
            ['USD', 'en_US', [120, 100], null],
            ['USD', 'en_US', [130, 110], null],
            ['ZAR', 'en_ZA', [9000, 9500], StockStatus::OutOfStock->value],
        ];

        foreach ($rows as [$currency, $locale, $prices, $availability]) {
            $store = Store::factory()->create([
                'settings' => ['locale_settings' => ['locale' => $locale, 'currency' => $currency]],
            ]);
            Url::factory()->withPrices($prices)->createOne([
                'product_id' => $product->id,
                'store_id' => $store->id,
                'availability' => $availability,
            ]);
        }
        $product = $product->fresh();
        $product->updatePriceCache();
        $product->updateInsightsCache();
        $product = $product->fresh();

        $this->assertLessThan(1000, ProductInsights::for($product)->stats->highest);
        $this->assertNotSame('No verdict: mixed currencies', ProductCardDto::fromProduct($product)->verdictReason);

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertSeeHtml('pb-where__currency">ZAR')
            ->assertDontSee('not ranked');
    }

    public function test_a_page_without_a_comparison_does_not_name_a_best_price(): void
    {
        $product = Product::factory()->create(['user_id' => $this->user->id]);

        foreach (['ZAR' => 'en_ZA', 'USD' => 'en_US'] as $currency => $locale) {
            $store = Store::factory()->create([
                'settings' => ['locale_settings' => ['locale' => $locale, 'currency' => $currency]],
            ]);
            Url::factory()->withPrices([100, 200])->createOne(['product_id' => $product->id, 'store_id' => $store->id]);
        }

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('Compare the stores below')
            ->assertDontSee('Best price at');
    }

    public function test_the_target_tile_names_the_listing_that_reached_it(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/pack', [60.0, 52.0], 7)
            ->create(['user_id' => $this->user->id, 'notify_price' => 65]);
        $store = $product->fresh()->getPriceCache()->first()->getStoreName();

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('Reached at '.$store.' ($52.00 pack)');
    }

    /**
     * Today's price can be a bad reading too. The verdict stays, with a note.
     */
    public function test_an_unusual_price_today_gets_a_check_note(): void
    {
        $prices = array_merge(array_fill(0, 30, 100.0), [20.0]);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => $this->user->id]);

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('Unusually low. Check the store page before you buy.');
    }

    public function test_the_delete_listing_confirmation_names_the_store_and_the_history(): void
    {
        $product = $this->product();
        $url = $product->urls()->first();
        $store = $product->getPriceCache()->first()->getStoreName();

        $action = Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->mountAction('delete', ['url' => $url->id])
            ->instance()
            ->getMountedAction();

        $this->assertSame('danger', $action->getColor());
        $this->assertSame('Delete the '.$store.' listing?', $action->getModalHeading());
        $this->assertSame('Its 2 recorded prices are deleted too.', $action->getModalDescription());
        $this->assertSame('Delete listing', $action->getModalSubmitAction()->getLabel());
    }

    public function test_deleting_a_listing_says_listing_deleted(): void
    {
        $product = $this->product();

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->callAction('delete', arguments: ['url' => $product->urls()->first()->id])
            ->assertNotified('Listing deleted');

        $this->assertSame(0, $product->urls()->count());
    }

    public function test_the_row_menu_trigger_announces_its_menu(): void
    {
        Livewire::test(ProductUrlStats::class, ['record' => $this->product()])
            ->assertSeeHtml('aria-haspopup="menu"')
            ->assertSeeHtml('pb-where__menu-trigger');
    }

    /**
     * On a phone the bottom bar holds Buy, so the panel Buy is hidden there.
     */
    public function test_the_panel_buy_is_hidden_on_phones(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product()]))
            ->assertOk()
            ->assertSee('pb-verdict__buy-link', false);
    }

    /**
     * The table shows pack prices when any listing is a pack, also when the
     * cheapest listing is a single item.
     */
    public function test_where_to_buy_shows_pack_prices_when_any_listing_is_a_pack(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/single', [10, 10])
            ->addUrlWithPrices('https://example.org/six-pack', [72, 72], 6)
            ->create(['user_id' => $this->user->id]);

        Livewire::test(ProductUrlStats::class, ['record' => $product->fresh()])
            ->assertSee('Pack price')
            ->assertSee('$72.00');
    }

    /**
     * An out-of-stock pack shows its pack price as well as its unit price.
     */
    public function test_an_out_of_stock_pack_shows_its_pack_price(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/single', [10, 10])
            ->addUrlWithPrices('https://example.org/six-pack', [72, 66], 6, StockStatus::OutOfStock)
            ->create(['user_id' => $this->user->id]);

        Livewire::test(ProductUrlStats::class, ['record' => $product->fresh()])
            ->assertSee('$11.00')
            ->assertSee('$66.00');
    }

    /**
     * A search link opens the Search tab. When the user leaves Search, the
     * page removes the query, so a reload opens the tab in ?tab=.
     */
    public function test_leaving_search_removes_the_search_query_from_the_url(): void
    {
        $product = Product::factory()->create(['user_id' => auth()->id()]);

        $this->get(ProductResource::getUrl('view', ['record' => $product]))
            ->assertOk()
            ->assertSee("url.searchParams.delete('searchQuery')", false);
    }

    /**
     * "Where to buy" has its own Add and Search actions.
     */
    public function test_where_to_buy_has_add_and_search_actions(): void
    {
        SettingsHelper::setSetting('integrated_services', [IntegratedServices::SearXng->value => ['enabled' => true, 'url' => 'http://search.test']]);
        SettingsHelper::$settings = null;
        $product = $this->product();

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertActionVisible('addUrl')
            ->assertSeeHtml('wire:click="mountAction(\'addUrl\')"')
            ->assertSee('Search')
            ->assertSeeHtml('$dispatch(\'pb-open-tab\'');
    }

    public function test_where_to_buy_hides_search_without_search(): void
    {
        $product = $this->product();

        Livewire::test(ProductUrlStats::class, ['record' => $product])
            ->assertActionVisible('addUrl')
            ->assertDontSeeHtml('$dispatch(\'pb-open-tab\'');
    }

    public function test_the_details_card_has_no_search_button(): void
    {
        SettingsHelper::setSetting('integrated_services', [IntegratedServices::SearXng->value => ['enabled' => true, 'url' => 'http://search.test']]);
        SettingsHelper::$settings = null;
        $product = $this->product();

        $html = (string) $this->get(ProductResource::getUrl('view', ['record' => $product]))->getContent();

        $this->assertStringNotContainsString('pb-details__find', $html);
    }

    /**
     * The Insights tab flags an unusual low the same way as Overview: an icon next to the price.
     */
    public function test_the_insights_tab_flags_an_unusual_low_like_overview(): void
    {
        $prices = array_map(fn (int $day): float => 98.0 + ($day % 7), range(1, 30));
        array_splice($prices, 10, 0, [40.0]);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', $prices)
            ->create(['user_id' => $this->user->id]);

        $response = $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))->assertOk();
        $link = 'href="'.e($product->view_url.'?tab=history&unusual=1').'" class="pb-tile__flag"';

        $response->assertDontSee('left out of the meter');
        $this->assertSame(2, substr_count($response->getContent(), $link));
    }

    /**
     * The target tile is neutral until the target is reached, like the alert badge on the card.
     */
    public function test_the_target_tile_is_purple_only_when_reached(): void
    {
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [120.0, 100.0])
            ->create(['user_id' => $this->user->id, 'notify_price' => 50]);

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('Your target')
            ->assertDontSee('pb-tile--alert', false);

        $product->update(['notify_price' => 150]);

        $this->get(ProductResource::getUrl('view', ['record' => $product->fresh()]))
            ->assertOk()
            ->assertSee('pb-tile pb-tile--alert', false);
    }
}
