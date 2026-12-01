<?php

namespace Tests\Feature\Services\Dashboard;

use App\Models\User;
use App\Services\Dashboard\DashboardLayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardLayoutServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_when_no_settings(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $keys = array_column($service->sections(), 'key');
        $this->assertSame(DashboardLayoutService::SECTION_KEYS, $keys);
        $this->assertTrue($service->isSectionVisible('buy_now'));
        $this->assertFalse($service->isSectionVisible('stat_bar'));
        $this->assertFalse($service->isSectionVisible('recently_dropped'));
        $this->assertTrue($service->isSectionVisible('needs_attention'));
        $this->assertTrue($service->isSectionVisible('alerts'));
        $this->assertSame([], $service->categoryOrder());
        $this->assertFalse($service->isCategoryCollapsed('3-7'));
    }

    public function test_toggle_section_persists_and_flips(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->toggleSection('buy_now');

        $this->assertFalse($service->isSectionVisible('buy_now'));
        $this->assertFalse((new DashboardLayoutService($user->fresh()))->isSectionVisible('buy_now'));
    }

    public function test_toggle_section_flips_from_hidden_default(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->toggleSection('stat_bar');

        $this->assertTrue($service->isSectionVisible('stat_bar'));
        $this->assertTrue((new DashboardLayoutService($user->fresh()))->isSectionVisible('stat_bar'));
    }

    public function test_stored_preference_overrides_default(): void
    {
        $user = User::factory()->create([
            'settings' => ['dashboard' => ['sections' => ['stat_bar' => ['visible' => true]]]],
        ]);
        $service = new DashboardLayoutService($user);

        $this->assertTrue($service->isSectionVisible('stat_bar'));
    }

    public function test_set_section_visible_persists_explicit_value(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->setSectionVisible('buy_now', false);
        $service->setSectionVisible('stat_bar', true);

        $fresh = new DashboardLayoutService($user->fresh());
        $this->assertFalse($fresh->isSectionVisible('buy_now'));
        $this->assertTrue($fresh->isSectionVisible('stat_bar'));
    }

    public function test_set_section_visible_ignores_unknown_key(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->setSectionVisible('not_a_section', true);

        $this->assertNull(data_get($user->fresh()->settings, 'dashboard.sections.not_a_section'));
    }

    public function test_toggle_section_ignores_unknown_key(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->toggleSection('not_a_section');

        $this->assertCount(5, $service->sections());
    }

    public function test_collapse_persists(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->toggleCategoryCollapse('3-7');

        $this->assertTrue($service->isCategoryCollapsed('3-7'));
        $service->toggleCategoryCollapse('3-7');
        $this->assertFalse($service->isCategoryCollapsed('3-7'));
    }

    public function test_set_category_order_persists(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->setCategoryOrder(['12', '3-7', 'uncategorized']);

        $this->assertSame(['12', '3-7', 'uncategorized'], $user->fresh()->settings['dashboard']['categories']['order']);
    }

    public function test_panels_are_collapsed_by_default_and_toggle_open(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $this->assertFalse($service->isPanelExpanded('needs_attention'));
        $this->assertFalse($service->isPanelExpanded('alerts'));

        $service->togglePanel('needs_attention');

        $fresh = new DashboardLayoutService($user->fresh());
        $this->assertTrue($fresh->isPanelExpanded('needs_attention'));
        $this->assertFalse($fresh->isPanelExpanded('alerts'));

        $fresh->togglePanel('needs_attention');
        $this->assertFalse((new DashboardLayoutService($user->fresh()))->isPanelExpanded('needs_attention'));
    }

    public function test_toggle_panel_ignores_unknown_key(): void
    {
        $user = User::factory()->create(['settings' => []]);

        (new DashboardLayoutService($user))->togglePanel('not_a_panel');

        $this->assertNull(data_get($user->fresh()->settings, 'dashboard.panels'));
    }

    public function test_several_categories_collapse_and_expand_in_one_write(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->toggleCategoryCollapse('3-7');
        $service->setCategoriesCollapsed(['12', '12', 'uncategorized'], true);

        $this->assertSame(['3-7', '12', 'uncategorized'], $user->fresh()->settings['dashboard']['categories']['collapsed']);

        $service->setCategoriesCollapsed(['12', 'uncategorized'], false);

        $this->assertSame(['3-7'], $user->fresh()->settings['dashboard']['categories']['collapsed']);
    }

    public function test_view_mode_defaults_to_cards_and_persists(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $this->assertSame(DashboardLayoutService::VIEW_CARDS, $service->viewMode());

        $service->setViewMode(DashboardLayoutService::VIEW_LIST);

        $this->assertSame(DashboardLayoutService::VIEW_LIST, (new DashboardLayoutService($user->fresh()))->viewMode());
    }

    public function test_set_view_mode_ignores_unknown_mode(): void
    {
        $user = User::factory()->create(['settings' => []]);
        $service = new DashboardLayoutService($user);

        $service->setViewMode('grid');

        $this->assertSame(DashboardLayoutService::VIEW_CARDS, $service->viewMode());
        $this->assertNull(data_get($user->fresh()->settings, 'dashboard.view'));
    }
}
