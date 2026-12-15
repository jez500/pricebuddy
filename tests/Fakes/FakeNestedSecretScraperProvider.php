<?php

namespace Tests\Fakes;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\TextInput;

/**
 * A fake provider whose secret input is inside a Section, and whose required
 * condition and helper text are closures that read the form.
 */
class FakeNestedSecretScraperProvider extends FakeScraperProvider
{
    public function settingsFields(): array
    {
        return [
            TextInput::make('mode'),
            Section::make('Credentials')->schema([
                TextInput::make('api_key')
                    ->required(fn (Get $get): bool => $get('mode') !== 'none')
                    ->helperText(fn (Get $get): string => 'Key for mode '.$get('mode').'.'),
            ]),
        ];
    }

    public function secretFields(): array
    {
        return ['api_key'];
    }
}
