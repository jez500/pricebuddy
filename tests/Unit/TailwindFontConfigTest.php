<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The app's Tailwind build loads after Filament's CSS. Its preflight sets the
 * font on `html`, so the build must use the font that the panel configures.
 */
class TailwindFontConfigTest extends TestCase
{
    public function test_the_sans_font_starts_with_the_panel_font(): void
    {
        $config = (string) file_get_contents(dirname(__DIR__, 2).'/tailwind.config.js');

        $this->assertMatchesRegularExpression(
            "/sans:\s*\[\s*'var\(--font-family,\s*ui-sans-serif\)'\s*,\s*\.\.\.defaultTheme\.fontFamily\.sans\s*\]/",
            $config,
        );
    }
}
