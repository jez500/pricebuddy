<?php

namespace App\Filament\Support;

use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;
use Filament\Support\View\Components\ColorMaps\ButtonComponentColorMap;

/**
 * Picks the shades of filled buttons in the brand colour.
 *
 * Filament 5 picks the first shade that passes WCAG AA with white text. White on
 * teal-600 is 3.7:1, so Filament falls back to teal-400 with dark text. The brand
 * uses white on teal-700 (5.5:1) in light mode, and dark text on teal-500 in dark
 * mode. Every other colour, and every outlined button, keeps the Filament shades.
 *
 * AppServiceProvider binds this class to ButtonComponent. Filament resolves the
 * component through the container, so buttons, toggle buttons and icon buttons
 * all use it.
 */
class BrandButtonComponent extends ButtonComponent
{
    /**
     * @param  array<int, string>  $color
     * @return array<string, int>
     */
    public function getColorMap(array $color): array
    {
        if ($this->isOutlined || ($color !== FilamentColor::getColor('primary'))) {
            return parent::getColorMap($color);
        }

        return ButtonComponentColorMap::make($color)
            ->lightBackground(bg: 700, hover: 800)
            ->darkBackground(bg: 500, hover: 400)
            ->get();
    }
}
