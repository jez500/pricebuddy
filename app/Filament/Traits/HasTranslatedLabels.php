<?php

namespace App\Filament\Traits;

use Illuminate\Support\Str;

use function Filament\Support\get_model_label;

/**
 * Translates the labels that Filament builds from a resource: the model
 * label, its plural, the navigation label and the navigation group.
 *
 * The plural comes from the English label and is then translated. Filament
 * would add an English plural ending to the translated label.
 */
trait HasTranslatedLabels
{
    public static function getModelLabel(): string
    {
        return __(static::$modelLabel ?? get_model_label(static::getModel()));
    }

    public static function getPluralModelLabel(): string
    {
        return __(static::$pluralModelLabel ?? Str::plural(static::$modelLabel ?? get_model_label(static::getModel())));
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel !== null
            ? __(static::$navigationLabel)
            : static::getTitleCasePluralModelLabel();
    }

    public static function getNavigationGroup(): ?string
    {
        return static::$navigationGroup !== null ? __(static::$navigationGroup) : null;
    }
}
