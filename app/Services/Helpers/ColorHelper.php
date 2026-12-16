<?php

namespace App\Services\Helpers;

use Filament\Support\Colors\Color;

class ColorHelper
{
    /**
     * The red, green and blue channels of a colour, as "r, g, b".
     *
     * Filament 5 shades are oklch() colours. Chart.js and rgb()/rgba() need
     * plain channels, so convert the shade first.
     */
    public static function rgbChannels(string $color): string
    {
        return trim(substr(Color::convertToRgb($color), 4, -1));
    }

    /**
     * An rgba() colour from any colour that Filament can convert.
     */
    public static function rgba(string $color, float $alpha): string
    {
        return 'rgba('.self::rgbChannels($color).', '.$alpha.')';
    }
}
