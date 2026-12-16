<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Filament\Pages\HomeDashboard;
use App\Filament\Pages\StatusPage;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\NotificationHistoryResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Widgets\PriceHistoryTable;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use App\Filament\Resources\TagResource;
use App\Filament\Resources\UserResource;
use App\Filament\Widgets\ProductStats;
use App\Livewire\ProductCardDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Throwable;

/**
 * The theme (resources/scss) restyles Filament through its `fi-*` classes and
 * markup. A Filament upgrade can rename a class or move an element, and the
 * rule then stops matching without an error. The 3 → 5 upgrade broke the top
 * bar, the page header, the list tabs and the buttons this way.
 *
 * This test reads the compiled theme, keeps each selector that names a
 * Filament class, and checks that it matches the markup of the key pages. A
 * selector for markup that these pages do not render (a modal, an empty
 * state, a notification) goes in STATE_ONLY with the reason.
 *
 * If this test fails after a Filament upgrade, find the new markup and fix the
 * rule. Do not add a selector to STATE_ONLY only to make the test pass.
 */
class ThemeSelectorContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Selectors for markup that the pages below do not render. The key is the
     * normalised selector, as the failure message prints it.
     *
     * @var array<string, string>
     */
    private const array STATE_ONLY = [
        '.fi-modal-heading' => 'Filament renders a modal heading only when the modal opens.',
        '.fi-body .fi-modal-footer-actions .fi-btn.fi-color-danger' => 'The delete confirmation modal. Filament renders it only when it opens.',
        '.fi-body .fi-modal-footer-actions .fi-btn.fi-color-danger .fi-icon' => 'The delete confirmation modal. Filament renders it only when it opens.',
    ];

    public function test_every_filament_selector_in_the_theme_matches_a_key_page(): void
    {
        $selectors = $this->filamentSelectors();
        $this->assertNotEmpty($selectors, 'The compiled theme has no Filament selectors.');

        $documents = $this->renderKeyPages();

        $unmatched = [];

        foreach ($selectors as $selector => $original) {
            if (array_key_exists($selector, self::STATE_ONLY)) {
                continue;
            }

            if (! $this->matchesAnyDocument($selector, $documents)) {
                $unmatched[$selector] = $original;
            }
        }

        $this->assertSame([], $unmatched, "These theme selectors match no key page. Fix the rule for the new Filament markup, or add the selector to STATE_ONLY with a reason:\n"
            .implode("\n", array_map(fn (string $selector, string $original): string => "  {$selector}    (from: {$original})", array_keys($unmatched), $unmatched)));
    }

    public function test_every_state_only_selector_is_still_in_the_theme(): void
    {
        $selectors = $this->filamentSelectors();

        $stale = array_diff(array_keys(self::STATE_ONLY), array_keys($selectors));

        $this->assertSame([], array_values($stale), 'Remove these STATE_ONLY entries: the theme no longer has them.');
    }

    /**
     * Filament 5 renders list page tabs inside .fi-sc-tabs, like form tabs. The
     * underlined form-tab rule then also matched the products list chips, and
     * its higher specificity removed the chip style. No tab rule may reach a
     * chip unless it is a chip rule.
     */
    public function test_no_other_tab_rule_reaches_the_products_list_chips(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Product::factory()->addUrlWithPrices('https://example.com/item', [10])->create(['user_id' => $user->id]);

        $document = HTMLDocument::createFromString($this->get(ProductResource::getUrl('index'))->assertOk()->getContent(), LIBXML_NOERROR);
        $chips = $document->querySelectorAll('.pb-chip');
        $this->assertGreaterThan(0, $chips->length, 'The products list has no chip tabs.');

        $tabSelectors = array_filter(
            array_keys($this->filamentSelectors()),
            fn (string $selector): bool => str_contains($selector, '.fi-tabs-item')
                && ! str_contains($selector, 'pb-chip')
                && ! str_contains($selector, '.fi-resource-products'),
        );

        foreach ($tabSelectors as $selector) {
            foreach ($chips as $chip) {
                $this->assertFalse($chip->matches($selector), "The tab rule `{$selector}` also styles the products list chips.");
            }
        }
    }

    /**
     * @param  array<string, HTMLDocument>  $documents
     */
    private function matchesAnyDocument(string $selector, array $documents): bool
    {
        foreach ($documents as $document) {
            try {
                if ($document->querySelector($selector) !== null) {
                    return true;
                }
            } catch (Throwable) {
                // The DOM extension does not support every selector. Treat an
                // unsupported selector as not matched, so somebody looks at it.
                return false;
            }
        }

        return false;
    }

    /**
     * @return array<string, HTMLDocument>
     */
    private function renderKeyPages(): array
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        // Filament shows the key binding of the search field only for a known platform.
        $this->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) Chrome/140.0 Safari/537.36');

        $tag = Tag::factory()->create(['user_id' => $user->id]);
        $product = Product::factory()
            ->addUrlWithPrices('https://example.com/item', [12, 10, 11, 9])
            ->addUrlWithPrices('https://example.org/item', [15, 14])
            ->create(['user_id' => $user->id, 'favourite' => true]);
        $product->tags()->attach($tag);
        $store = Store::query()->firstOrFail();

        $pages = [
            'dashboard' => HomeDashboard::getUrl(),
            'products' => ProductResource::getUrl('index'),
            'product' => ProductResource::getUrl('view', ['record' => $product]),
            'product-history' => ProductResource::getUrl('view', ['record' => $product, 'tab' => 'history']),
            'product-edit' => ProductResource::getUrl('edit', ['record' => $product]),
            'product-create' => ProductResource::getUrl('create'),
            'stores' => StoreResource::getUrl('index'),
            'store-edit' => StoreResource::getUrl('edit', ['record' => $store]),
            'settings' => AppSettingsPage::getUrl(),
            'status' => StatusPage::getUrl(),
            'users' => UserResource::getUrl('index'),
            'user-edit' => UserResource::getUrl('edit', ['record' => $user]),
            'tags' => TagResource::getUrl('index'),
            'product-sources' => ProductSourceResource::getUrl('index'),
            'logs' => LogMessageResource::getUrl('index'),
            'notification-histories' => NotificationHistoryResource::getUrl('index'),
        ];

        $documents = [];

        foreach ($pages as $name => $url) {
            $documents[$name] = HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
        }

        // Lazy components render a placeholder in the page, so render them on their own.
        $components = [
            'dashboard-products' => Livewire::test(ProductStats::class),
            'product-history-table' => Livewire::test(PriceHistoryTable::class, ['record' => $product]),
            'product-card-detail' => Livewire::test(ProductCardDetail::class, ['product' => $product]),
            'product-compare' => Livewire::test(ProductCardDetail::class, ['product' => $product, 'compare' => true]),
        ];

        foreach ($components as $name => $component) {
            $documents[$name] = HTMLDocument::createFromString('<!DOCTYPE html><html><body class="fi-body">'.$component->html().'</body></html>', LIBXML_NOERROR);
        }

        auth()->logout();
        $documents['login'] = HTMLDocument::createFromString($this->get(filament()->getLoginUrl())->assertOk()->getContent(), LIBXML_NOERROR);

        return $documents;
    }

    /**
     * Each selector in the compiled theme that names a Filament class, keyed by
     * its normalised form. The value is the selector as the theme writes it.
     *
     * @return array<string, string>
     */
    private function filamentSelectors(): array
    {
        $css = file_get_contents($this->compiledThemePath());
        $css = preg_replace('#/\*.*?\*/#s', '', $css);

        $selectors = [];

        preg_match_all('/([^{};]+)\{/', $css, $matches);

        foreach ($matches[1] as $prelude) {
            $prelude = trim($prelude);

            if (($prelude === '') || str_starts_with($prelude, '@') || preg_match('/^(from|to|\d+%)/', $prelude)) {
                continue;
            }

            foreach ($this->splitSelectorList($prelude) as $selector) {
                // Only selectors that depend on Filament markup. `.fi-body` alone
                // only raises the specificity of a rule for the app's own classes.
                if (! preg_match('/\.fi-(?!body\b)[a-z]/', $selector)) {
                    continue;
                }

                $normalised = $this->normalise($selector);

                if ($normalised !== '') {
                    $selectors[$normalised] ??= $selector;
                }
            }
        }

        ksort($selectors);

        return $selectors;
    }

    /**
     * Removes what static markup cannot show: the colour mode, pseudo-elements,
     * and user-action states such as hover and focus. Alpine sets `.fi-active`
     * on the tabs of the product page and of forms in the browser only.
     */
    private function normalise(string $selector): string
    {
        $selector = preg_replace('/^(html:not\(\.dark\)|html\.dark|\.dark)\s+/', '', trim($selector));
        $selector = preg_replace('/::?(before|after|placeholder|marker|selection|-webkit-[a-z-]+)\b/', '', $selector);
        $selector = preg_replace('/:(hover|focus-visible|focus-within|focus|active|visited)\b/', '', $selector);
        $selector = preg_replace('/\.fi-tabs-item\.fi-active\b/', '.fi-tabs-item', $selector);
        $selector = preg_replace('/\s+/', ' ', $selector);

        return trim($selector);
    }

    /**
     * Splits a selector list at the top-level commas only, so `:is(a, b)` stays whole.
     *
     * @return list<string>
     */
    private function splitSelectorList(string $prelude): array
    {
        $parts = [];
        $depth = 0;
        $current = '';

        foreach (mb_str_split($prelude) as $character) {
            if ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                $depth--;
            } elseif (($character === ',') && ($depth === 0)) {
                $parts[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $parts[] = trim($current);

        return array_values(array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    private function compiledThemePath(): string
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Run `npm run build` before this test.');

        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $file = $manifest['resources/scss/app.scss']['file'] ?? null;
        $this->assertNotNull($file, 'The Vite manifest has no entry for resources/scss/app.scss.');

        return public_path('build/'.$file);
    }
}
