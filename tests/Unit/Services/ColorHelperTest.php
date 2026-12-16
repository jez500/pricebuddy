<?php

namespace Tests\Unit\Services;

use App\Services\Helpers\ColorHelper;
use Filament\Support\Colors\Color;
use Tests\TestCase;

class ColorHelperTest extends TestCase
{
    /**
     * Filament 5 shades are oklch() colours. rgba() needs plain channels.
     */
    public function test_rgb_channels_converts_an_oklch_shade(): void
    {
        $this->assertStringStartsWith('oklch(', Color::Blue[500]);
        $this->assertMatchesRegularExpression('/^\d{1,3}, \d{1,3}, \d{1,3}$/', ColorHelper::rgbChannels(Color::Blue[500]));
    }

    public function test_rgb_channels_converts_hex_and_rgb_colours(): void
    {
        $this->assertSame('255, 0, 0', ColorHelper::rgbChannels('#ff0000'));
        $this->assertSame('1, 2, 3', ColorHelper::rgbChannels('rgb(1, 2, 3)'));
    }

    public function test_rgba_builds_a_colour_with_opacity(): void
    {
        $this->assertSame('rgba(255, 0, 0, 0.4)', ColorHelper::rgba('#ff0000', 0.4));
        $this->assertSame('rgba(255, 0, 0, 1)', ColorHelper::rgba('#ff0000', 1));
    }
}
