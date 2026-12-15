<?php

namespace App\Filament\Concerns;

use Closure;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Component;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Illuminate\Support\Carbon;

/**
 * "Apply the new settings to": all past prices, prices since a date, or new prices only.
 * Shown once a setting that changes how prices are worked out has been changed, on the
 * store form (price adjustments) and the listing forms (ignore shipping).
 */
trait HasPastPricesFields
{
    public const string PAST_PRICES_APPLY = 'price_adjustments_apply';

    public const string PAST_PRICES_SINCE = 'price_adjustments_since';

    /**
     * @param  Closure  $changed  whether the setting was changed, with the usual Filament injections
     * @param  bool  $offerNewOnly  whether "New prices only" is a choice
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    protected static function makePastPricesFields(Closure $changed, bool $dehydrated = true, bool $offerNewOnly = true, ?string $label = null): array
    {
        return [
            Radio::make(self::PAST_PRICES_APPLY)
                ->label($label ?? __('Apply the new settings to'))
                ->options(array_filter([
                    'all' => __('All past prices'),
                    'since' => __('Prices since a date'),
                    'new' => $offerNewOnly ? __('New prices only') : null,
                ]))
                ->afterStateHydrated(fn (Radio $component, ?string $state) => $component->state($state ?? 'all'))
                ->live()
                ->dehydrated($dehydrated)
                ->visible($changed)
                ->columnSpanFull(),
            DatePicker::make(self::PAST_PRICES_SINCE)
                ->label(__('Since'))
                ->maxDate(now())
                ->required()
                ->dehydrated($dehydrated)
                ->visible(fn (Get $get, Component $component): bool => $get(self::PAST_PRICES_APPLY) === 'since'
                    && (bool) $component->evaluate($changed)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function shouldRecalculatePastPrices(array $data): bool
    {
        return ($data[self::PAST_PRICES_APPLY] ?? 'all') !== 'new';
    }

    /**
     * Midnight of the chosen date, or null for all past prices.
     *
     * @param  array<string, mixed>  $data
     */
    public static function pastPricesSince(array $data): ?Carbon
    {
        $since = $data[self::PAST_PRICES_SINCE] ?? null;

        return ($data[self::PAST_PRICES_APPLY] ?? 'all') === 'since' && filled($since)
            ? Carbon::parse($since)->startOfDay()
            : null;
    }
}
