<?php

namespace Tests\Feature;

use Tests\TestCase;

class GermanTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('Speichern', __('Save', [], 'de'));
        $this->assertSame('3 Angebote', trans_choice(':count listing|:count listings', 3, [], 'de'));
    }

    public function test_filament_strings_use_the_informal_form(): void
    {
        $this->assertSame('Bist du sicher, dass du das tun möchtest?', __('filament-actions::modal.confirmation', [], 'de'));
        $this->assertSame('Wähle eine Option', __('filament-forms::components.select.placeholder', [], 'de'));
        $this->assertSame('Melde dich an.', __('filament-panels::pages/auth/login.heading', [], 'de'));
    }

    public function test_untouched_filament_strings_keep_their_translation(): void
    {
        $this->assertSame('Abbrechen', __('filament-actions::modal.actions.cancel.label', [], 'de'));
        $this->assertSame('Anmelden', __('filament-panels::pages/auth/login.title', [], 'de'));
    }
}
