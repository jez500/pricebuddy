<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The panel font must apply to the whole app. The only Tailwind build is the
 * panel theme, which imports Filament's theme. Filament's theme sets the sans
 * font to the font that the panel configures. The app's Sass build must not
 * add a second Tailwind preflight, because that preflight would reset the font.
 */
class TailwindFontConfigTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    public function test_the_theme_imports_the_filament_theme(): void
    {
        $this->assertStringContainsString(
            "@import '../../../../vendor/filament/filament/resources/css/theme.css';",
            $this->read('resources/css/filament/admin/theme.css'),
        );
    }

    public function test_the_filament_theme_uses_the_panel_font(): void
    {
        $this->assertMatchesRegularExpression(
            '/--font-sans:\s*var\(--font-family\)/',
            $this->read('vendor/filament/filament/resources/css/index.css'),
        );
    }

    public function test_the_sass_build_has_no_tailwind_preflight(): void
    {
        $scss = $this->read('resources/scss/app.scss');

        $this->assertStringNotContainsString('@tailwind', $scss);
        $this->assertStringNotContainsString('tailwindcss', $scss);
    }
}
