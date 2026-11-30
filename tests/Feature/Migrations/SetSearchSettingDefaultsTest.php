<?php

namespace Tests\Feature\Migrations;

use App\Services\Helpers\SettingsHelper;
use App\Settings\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

class SetSearchSettingDefaultsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * On a new install this migration runs before later settings migrations. It must
     * not write an error to the log, because the user sees that log in the app.
     */
    public function test_a_partly_migrated_settings_table_writes_no_error_log(): void
    {
        DB::table('settings')->where('group', 'app')->where('name', 'currency_conversion')->delete();
        app()->forgetInstance(AppSettings::class);
        SettingsHelper::$settings = null;
        $before = LogMessage::query()->count();

        $migration = require database_path('migrations/2025_04_23_094230_set_search_setting_defaults.php');
        $migration->up();

        $this->assertSame($before, LogMessage::query()->count());
    }
}
