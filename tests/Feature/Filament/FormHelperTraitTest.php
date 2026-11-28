<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\Section;
use Tests\TestCase;

class FormHelperTraitTest extends TestCase
{
    public function test_make_settings_section_returns_a_fieldset_when_flat(): void
    {
        $component = AppSettingsPage::makeSettingsSection('Example', 'root', 'sub', [], 'desc', flat: true);

        $this->assertInstanceOf(Fieldset::class, $component);
    }

    public function test_make_settings_section_returns_a_section_by_default(): void
    {
        $component = AppSettingsPage::makeSettingsSection('Example', 'root', 'sub', [], 'desc');

        $this->assertInstanceOf(Section::class, $component);
    }
}
