<?php

namespace App\Filament\Forms;

use App\Enums\Icons;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Get;

/**
 * Form fields shared by every form that adds or edits a product URL.
 *
 * The optional settings sit behind a "More settings" link. The link only shows and
 * hides them in the browser, so their values are always saved with the form.
 */
class UrlSettingsFields
{
    public static function priceFactor(): TextInput
    {
        return TextInput::make('price_factor')
            ->label(__('Price factor'))
            ->numeric()
            ->default(1)
            ->minValue(0.01)
            ->required()
            ->hintIcon(Icons::Help->value, __('The number of items at this URL. The unit price is the price divided by this number'));
    }

    /**
     * @param  array<int, Component>  $components
     * @param  array<int, string>  $expandWhenFilled  fields that open the settings when they have a value other than the default
     */
    public static function moreSettings(array $components, array $expandWhenFilled = ['price_factor', 'variant.values', 'ignore_shipping']): Group
    {
        return Group::make([
            View::make('filament.forms.more-settings-toggle'),
            Group::make($components)
                ->extraAttributes([
                    'x-show' => 'moreSettings',
                    'x-cloak' => true,
                ]),
        ])
            ->columnSpanFull()
            ->extraAttributes(fn (Get $get): array => [
                'x-data' => '{ moreSettings: '.(self::hasNonDefaultValue($get, $expandWhenFilled) ? 'true' : 'false').' }',
                // Show the settings when the form fails validation, in case the error is in them.
                'x-on:form-validation-error.window' => 'moreSettings = true',
            ]);
    }

    /**
     * @param  array<int, string>  $fields
     */
    protected static function hasNonDefaultValue(Get $get, array $fields): bool
    {
        foreach ($fields as $field) {
            $value = $get($field);

            if ($field === 'price_factor') {
                if (filled($value) && (float) $value !== 1.0) {
                    return true;
                }

                continue;
            }

            if (filled($value) && $value !== false) {
                return true;
            }
        }

        return false;
    }
}
