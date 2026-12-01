<?php

namespace Tests\Unit\Services;

use App\Services\Helpers\ScheduleHelper;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleHelperTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsHelper::$settings = null;
        SettingsHelper::setSetting('default_locale_settings', ['locale' => 'en', 'currency' => 'USD']);
    }

    public function test_cron_translator_locale_reduces_regional_locales_to_their_language()
    {
        $this->assertSame('de', ScheduleHelper::cronTranslatorLocale('de_DE'));
        $this->assertSame('en', ScheduleHelper::cronTranslatorLocale('en-AU'));
        $this->assertSame('fr', ScheduleHelper::cronTranslatorLocale('fr'));
    }

    public function test_cron_translator_locale_keeps_supported_regional_translations()
    {
        $this->assertSame('zh-TW', ScheduleHelper::cronTranslatorLocale('zh_TW'));
        $this->assertSame('zh-TW', ScheduleHelper::cronTranslatorLocale('zh-tw'));
        $this->assertSame('zh', ScheduleHelper::cronTranslatorLocale('zh_CN'));
    }

    public function test_cron_translator_locale_falls_back_to_english()
    {
        $this->assertSame('en', ScheduleHelper::cronTranslatorLocale('xx_XX'));
        $this->assertSame('en', ScheduleHelper::cronTranslatorLocale(''));
    }

    public function test_parse_cron_expression_works_with_a_regional_locale()
    {
        $english = ScheduleHelper::parseCronExpression('0 6 * * *');

        SettingsHelper::setSetting('default_locale_settings.locale', 'de_DE');
        $german = ScheduleHelper::parseCronExpression('0 6 * * *');

        $this->assertNotSame(ScheduleHelper::getInvalidCronText(), $english);
        $this->assertNotSame(ScheduleHelper::getInvalidCronText(), $german);
        $this->assertNotSame($english, $german);
    }

    public function test_parse_cron_expression_still_flags_invalid_expressions()
    {
        SettingsHelper::setSetting('default_locale_settings.locale', 'de_DE');

        $this->assertSame(ScheduleHelper::getInvalidCronText(), ScheduleHelper::parseCronExpression('not a cron'));
    }
}
