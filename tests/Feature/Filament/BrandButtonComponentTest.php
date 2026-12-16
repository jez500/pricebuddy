<?php

namespace Tests\Feature\Filament;

use App\Filament\Support\BrandButtonComponent;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;
use Tests\TestCase;

class BrandButtonComponentTest extends TestCase
{
    public function test_the_container_resolves_the_brand_button_component(): void
    {
        $this->assertInstanceOf(BrandButtonComponent::class, ButtonComponent::make());
        $this->assertInstanceOf(BrandButtonComponent::class, ButtonComponent::make(isOutlined: true));
        $this->assertTrue(ButtonComponent::make(isOutlined: true)->isOutlined);
    }

    /**
     * White on teal-600 is 3.7:1, so Filament picks teal-400 with dark text.
     * The brand keeps white text on teal-700 in light mode, and dark text on
     * teal-500 in dark mode.
     */
    public function test_filled_primary_buttons_use_the_brand_shades(): void
    {
        $classes = FilamentColor::getComponentClasses(ButtonComponent::class, 'primary');

        $this->assertContains('fi-bg-color-700', $classes);
        $this->assertContains('hover:fi-bg-color-800', $classes);
        $this->assertContains('dark:fi-bg-color-500', $classes);
        $this->assertContains('dark:hover:fi-bg-color-400', $classes);
        $this->assertTrue(
            in_array('fi-text-color-0', $classes, true) || in_array('fi-text-color-50', $classes, true),
            'Light mode needs light text on teal-700. Classes: '.implode(' ', $classes),
        );
        $this->assertNotEmpty(
            preg_grep('/^dark:fi-text-color-(800|900|950)$/', $classes),
            'Dark mode needs dark text on teal-500. Classes: '.implode(' ', $classes),
        );
    }

    public function test_other_colours_keep_the_filament_shades(): void
    {
        $danger = FilamentColor::getColor('danger');

        $this->assertSame(
            (new ButtonComponent)->getColorMap($danger),
            ButtonComponent::make()->getColorMap($danger),
        );
    }

    public function test_outlined_primary_buttons_keep_the_filament_shades(): void
    {
        $primary = FilamentColor::getColor('primary');

        $this->assertSame(
            (new ButtonComponent(isOutlined: true))->getColorMap($primary),
            ButtonComponent::make(isOutlined: true)->getColorMap($primary),
        );
    }
}
