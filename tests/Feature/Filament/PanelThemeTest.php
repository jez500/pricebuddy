<?php

namespace Tests\Feature\Filament;

use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Tests\TestCase;

class PanelThemeTest extends TestCase
{
    /**
     * Each colour slot has one meaning in the redesign. Teal is brand and
     * actions, green is a good price, rose is a bad price, violet is a user
     * alert, amber is system health and zinc is the neutral gray.
     */
    public function test_panel_uses_the_redesign_colour_slots(): void
    {
        $colors = Filament::getPanel('admin')->getColors();

        $this->assertSame(Color::Teal, $colors['primary']);
        $this->assertSame(Color::Zinc, $colors['gray']);
        $this->assertSame(Color::Green, $colors['success']);
        $this->assertSame(Color::Rose, $colors['danger']);
        $this->assertSame(Color::Amber, $colors['warning']);
        $this->assertSame(Color::Violet, $colors['info']);
    }
}
