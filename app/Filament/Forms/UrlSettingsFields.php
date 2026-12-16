<?php

namespace App\Filament\Forms;

use App\Enums\Icons;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Js;

/**
 * Form fields shared by every form that adds or edits a product URL.
 *
 * The optional settings sit behind a "More settings" switch.
 */
class UrlSettingsFields
{
    /**
     * The form state key of the "More settings" switch. It is not saved.
     */
    public const string MORE_SETTINGS = 'show_more_settings';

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
     * The optional settings, behind a "More settings" switch. The switch starts on when
     * one of the settings has a value other than its default.
     *
     * Hidden settings are still validated and saved, so turning the switch off never clears them.
     *
     * @param  array<int, Component>  $components
     * @param  array<int, string>  $expandWhenFilled  fields that turn the switch on when they have a value other than the default
     */
    public static function moreSettings(array $components, array $expandWhenFilled = ['price_factor', 'variant.values', 'variant.id', 'ignore_shipping']): Group
    {
        return Group::make([
            Toggle::make(self::MORE_SETTINGS)
                ->label(__('More settings'))
                ->dehydrated(false)
                ->live()
                ->afterStateHydrated(fn (Toggle $component, Get $get) => $component->state(self::hasNonDefaultValue($get, $expandWhenFilled))),
            Group::make($components)
                ->columns(2)
                // Hide with CSS only, so the settings are still validated and saved.
                ->extraAttributes(fn (Get $get, Group $component): array => [
                    'class' => $get(self::MORE_SETTINGS) ? '' : 'hidden',
                    // Filament sends "expand" to the parents of a field that failed validation.
                    'x-on:expand' => '$wire.set('.Js::from(self::switchStatePath($component)).', true)',
                    // The browser stops the submit when a hidden field fails its own checks, such as
                    // an empty required field. Show the settings, so the user can see the field.
                    'x-on:invalid.capture' => '$wire.set('.Js::from(self::switchStatePath($component)).', true)',
                ]),
        ])->columnSpanFull();
    }

    /**
     * The full state path of the switch, next to the given component.
     */
    protected static function switchStatePath(Group $component): string
    {
        $path = $component->getStatePath();

        return $path === '' ? self::MORE_SETTINGS : $path.'.'.self::MORE_SETTINGS;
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
