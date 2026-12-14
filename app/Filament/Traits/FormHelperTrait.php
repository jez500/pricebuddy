<?php

namespace App\Filament\Traits;

use Closure;
use Filament\Forms\Components\Component;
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
            ->viewData(['heading' => __($heading)]);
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
     * A section card of fields, with a heading and a line of help text, for one group in a tab.
     *
     * @param  array<int, Component>  $schema
     * @param  string|HtmlString|Closure(): (string|HtmlString)|null  $description
     */
    public static function makeSection(string $label, string|HtmlString|Closure|null $description, array $schema, int $columns = 2): Section
    {
        return Section::make(__($label))
            ->description($description)
            ->schema($schema)
            ->columns($columns);
    }

    public static function makeSettingsSection(
        string $label,
        string $rootPath,
        string $subPath,
        array $schema = [],
        string|HtmlString|null $description = null,
        int $cols = 2,
    ): Section {
        $inner = Group::make([
            Toggle::make($subPath.'.enabled')->reactive(),

            // Only make additional settings if schema exists.
            Group::make($schema)
                ->columns($cols)
                ->statePath($subPath)
                ->hidden(fn ($get) => ! $get($subPath.'.enabled') || empty($schema))
                ->reactive(),
        ])->statePath($rootPath);

        return Section::make(__($label))
            ->description($description)
            ->schema([$inner]);
    }
}
