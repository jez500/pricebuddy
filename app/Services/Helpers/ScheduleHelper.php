<?php

namespace App\Services\Helpers;

use App\Console\Commands\FetchAll;
use App\Console\Commands\FetchDue;
use App\Console\Commands\FetchExchangeRates;
use App\Models\UrlResearch;
use Illuminate\Console\Scheduling\Schedule;
use Lorisleiva\CronTranslator\CronTranslator;
use Lorisleiva\CronTranslator\LanguageLoader;
use Throwable;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

class ScheduleHelper
{
    /**
     * Invalid cron expression text.
     */
    public static function getInvalidCronText(): string
    {
        return __('Invalid cron expression');
    }

    /**
     * Parse cron expression and return a human-readable string or huma-readable invalid text.
     */
    public static function parseCronExpression(?string $expression): string
    {
        try {
            return CronTranslator::translate($expression, self::cronTranslatorLocale(CurrencyHelper::getLocale()));
        } catch (Throwable $e) {
            return self::getInvalidCronText();
        }
    }

    /**
     * cron-translator only ships language folders (de, en, fr, ...), so a regional
     * locale like de_DE or en-AU is reduced to its language. Unknown languages fall
     * back to English instead of failing the whole description.
     */
    public static function cronTranslatorLocale(string $locale): string
    {
        $language = strtolower((string) strtok(str_replace('-', '_', $locale), '_'));

        if ($language === '') {
            return 'en';
        }

        try {
            new LanguageLoader($language);

            return $language;
        } catch (Throwable) {
            return 'en';
        }
    }

    /**
     * Register the scheduled commands for the application. Abstracted for testing.
     */
    public static function registerSchedule(Schedule $schedule): void
    {
        // Check for new prices on the global schedule (products without a custom interval)
        $schedule->command(FetchAll::COMMAND, ['--log'])
            ->cron(SettingsHelper::getSetting('scrape_schedule', '0 6 * * *'));
        // Check for new prices on products with a custom interval that are due
        $schedule->command(FetchDue::COMMAND, ['--log'])
            ->everyMinute()
            // The command only enqueues jobs, so it finishes in seconds. Cap the
            // lock so a crashed/unclean run can't block the next minute for the
            // 24h default.
            ->withoutOverlapping(5);
        // Fetch exchange rates for currency conversion. The command does nothing while
        // conversion is off. The ECB publishes its daily rates at around 16:00 CET. It runs
        // in the background: a cache rebuild after new rates would delay the minute scrape.
        $schedule->command(FetchExchangeRates::COMMAND)->dailyAt('17:00')->withoutOverlapping(30)->runInBackground();
        // Prune old log messages
        $schedule->command('model:prune', ['--model' => [LogMessage::class]])->daily();
        // Prune search research results.
        $schedule->command('model:prune', ['--model' => [UrlResearch::class]])->daily();
        // Prune expired Sanctum tokens
        $schedule->command('sanctum:prune-expired', ['--hours' => 24])->daily();
    }
}
