<?php

namespace App\Enums;

/**
 * Why a listing's last check failed, when the reason is known.
 */
enum CheckFailureReason: string
{
    case PriceBelowRange = 'price_below_range';
    case PriceAboveRange = 'price_above_range';

    public function label(): string
    {
        return match ($this) {
            self::PriceBelowRange => __('price under the product\'s "Ignore if under" amount'),
            self::PriceAboveRange => __('price over the product\'s "Ignore if over" amount'),
        };
    }
}
