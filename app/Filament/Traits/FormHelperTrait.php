<?php

namespace App\Filament\Traits;

use Closure;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

trait FormHelperTrait
{
    public static function makeFormHeading(string $heading): ViewField
    {
        return ViewField::make(Str::slug($heading))
            ->view('components.form_heading')
            ->viewData(['heading' => $heading]);
    }

    /**
     * A line of help text, for example at the top of a tab.
     *
     * @param  string|HtmlString|Closure(): (string|HtmlString)  $description
     */
    public static function makeFormDescription(string $key, string|HtmlString|Closure $description): ViewField
    {
        return ViewField::make($key.'-description')
            ->view('components.form_description')
            ->viewData(fn (): array => [
                'description' => $description instanceof Closure ? $description() : $description,
            ])
            ->columnSpanFull();
    }

    /**
     * A labelled box of fields with a line of help text at the top, for one group in a tab.
     *
     * @param  array<int, Component>  $schema
     * @param  string|Closure(): string|null  $description
     */
    public static function makeFieldset(string $label, string|Closure|null $description, array $schema, int $columns = 2): Fieldset
    {
        return Fieldset::make($label)
            ->schema(array_values(array_filter([
                $description !== null ? self::makeFormDescription(Str::slug($label), $description) : null,
                ...$schema,
            ])))
            ->columns($columns);
    }

    public static function makeSettingsSection(
        string $label,
        string $rootPath,
        string $subPath,
        array $schema = [],
        string|HtmlString|null $description = null,
        bool $flat = false,
        int $cols = 2,
    ): Section|Fieldset {
        $inner = Group::make([
            Toggle::make($subPath.'.enabled')->reactive(),

            // Only make additional settings if schema exists.
            Group::make($schema)
                ->columns($cols)
                ->statePath($subPath)
                ->hidden(fn ($get) => ! $get($subPath.'.enabled') || empty($schema))
                ->reactive(),
        ])->statePath($rootPath);

        if ($flat) {
            return Fieldset::make($label)
                ->schema(array_values(array_filter([
                    filled($description) ? self::makeFormDescription(Str::slug($label), $description) : null,
                    $inner->columnSpanFull(),
                ])))
                ->columns(1);
        }

        return Section::make($label)
            ->description($description)
            ->schema([$inner]);
    }
}
