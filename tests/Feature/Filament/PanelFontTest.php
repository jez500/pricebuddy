<?php

namespace Tests\Feature\Filament;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Headings use Inter at weight 800, so the panel must load that weight.
 */
class PanelFontTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_loads_inter_at_weight_800(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame('Inter', $panel->getFontFamily());
        $this->assertStringContainsString('800', (string) $panel->getFontUrl());
    }

    public function test_the_page_links_the_font_with_weight_800(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')
            ->assertOk()
            ->assertSee('family=inter:400,500,600,700,800', false);
    }
}
