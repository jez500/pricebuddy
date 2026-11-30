<?php

namespace Tests\Unit\Services;

use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsHelperTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each formatted price reads two settings. The products list formats many
     * prices, so a check for the settings table on each read adds hundreds of
     * queries to one page.
     */
    public function test_reading_settings_checks_for_the_settings_table_once(): void
    {
        SettingsHelper::$settings = null;
        SettingsHelper::getSettings();

        $tableChecks = 0;
        DB::listen(function ($query) use (&$tableChecks): void {
            if (str_contains(strtolower($query->sql), 'information_schema') || str_contains($query->sql, 'sqlite_master')) {
                $tableChecks++;
            }
        });

        for ($i = 0; $i < 10; $i++) {
            SettingsHelper::getSetting('default_locale_settings.currency');
        }

        $this->assertSame(0, $tableChecks);
    }

    public function test_settings_still_read_their_saved_value(): void
    {
        SettingsHelper::setSetting('log_retention_days', 14);

        $this->assertSame(14, SettingsHelper::getSetting('log_retention_days'));
    }
}
