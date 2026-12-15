<?php

namespace Tests\Feature\Filament;

use Filament\Schemas\Components\Section;
use App\Filament\Pages\AppSettingsPage;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class FormHelperTraitTest extends TestCase
{
    public function test_make_settings_section_returns_a_section(): void
    {
        $component = AppSettingsPage::makeSettingsSection('Example', 'root', 'sub', [], 'desc');

        $this->assertInstanceOf(Section::class, $component);
        $this->assertSame('desc', $component->getDescription());
    }

    public function test_make_settings_section_translates_its_title(): void
    {
        app('translator')->addLines(['*.Example' => 'Beispiel'], 'de');
        App::setLocale('de');

        $component = AppSettingsPage::makeSettingsSection('Example', 'root', 'sub');

        $this->assertSame('Beispiel', $component->getHeading());
    }

    public function test_make_section_returns_a_section_with_heading_and_description(): void
    {
        $component = AppSettingsPage::makeSection('Details', 'Help text', [TextInput::make('name')]);

        $this->assertInstanceOf(Section::class, $component);
        $this->assertSame('Details', $component->getHeading());
        $this->assertSame('Help text', $component->getDescription());
    }
}
