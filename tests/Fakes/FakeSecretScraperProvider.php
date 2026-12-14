<?php

namespace Tests\Fakes;

use Filament\Forms\Components\TextInput;

class FakeSecretScraperProvider extends FakeScraperProvider
{
    public function settingsFields(): array
    {
        return [TextInput::make('api_key')->password()->revealable()];
    }

    public function secretFields(): array
    {
        return ['api_key'];
    }
}
