<?php

namespace App\Filament\Concerns;

use App\Models\Url;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The listing's "Ignore shipping" switch, for the two forms that edit a listing. Shown
 * when the listing's store adds shipping, and while it is on, so it can be turned off.
 */
trait HasIgnoreShippingFields
{
    use HasPastPricesFields;

    /**
     * @return array<int, Component>
     */
    protected static function makeIgnoreShippingFields(?Url $url): array
    {
        if (! $url || (! $url->store?->hasShipping() && ! $url->ignore_shipping)) {
            return [];
        }

        return [
            Toggle::make('ignore_shipping')
                ->label(__('Ignore shipping'))
                ->helperText(__('Leave shipping out of this listing\'s price, e.g. when you combine orders at this store. Tax adjustments still apply.'))
                ->live(),
            ...self::makePastPricesFields(fn (Get $get): bool => (bool) $get('ignore_shipping') !== (bool) $url->ignore_shipping),
        ];
    }

    /**
     * Set a changed "Ignore shipping" on the listing before its URL is changed, so the
     * price the new URL records already follows it. Nothing is saved yet. Returns the
     * previous value, for saveIgnoreShipping().
     *
     * @param  array<string, mixed>  $data
     */
    protected static function prepareIgnoreShipping(Url $url, array $data): bool
    {
        $previous = (bool) $url->ignore_shipping;

        if (array_key_exists('ignore_shipping', $data)) {
            $url->ignore_shipping = (bool) $data['ignore_shipping'];
        }

        return $previous;
    }

    /**
     * Save a changed "Ignore shipping" and recalculate past prices as chosen. Call it
     * inside the edit's database transaction, so a failure keeps the old value and the
     * old prices together, and before syncStoredPricesForCurrentFactor(), which then sets
     * every unit price.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function saveIgnoreShipping(Url $url, array $data, bool $previous): void
    {
        if (! array_key_exists('ignore_shipping', $data) || (bool) $data['ignore_shipping'] === $previous) {
            return;
        }

        $url->forceFill(['ignore_shipping' => (bool) $data['ignore_shipping']])->save();

        if (self::shouldRecalculatePastPrices($data)) {
            $url->recalculatePrices(self::pastPricesSince($data));
        }
    }
}
