<?php

namespace Tests;

use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\HostResolver;
use App\Settings\AppSettings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Prevent issues with test variables no being used.
        Artisan::call('config:clear');

        // Ensure we're always using the test database.
        config()->set('database.connections.mariadb.host', 'tests_db');

        // Drop any cached settings instance so each test loads settings fresh
        // from the migrated database. A singleton loaded before the settings
        // rows exist marks them as "default-loaded", which makes a later
        // AppSettings::save() throw MissingSettings.
        app()->forgetInstance(AppSettings::class);

        // SettingsHelper keeps settings in a static property, which survives
        // between tests in the same process. Clear it so one test's settings
        // (for example an AI provider) do not leak into the next test.
        SettingsHelper::$settings = null;

        // No test does a real DNS lookup. Every hostname resolves to a public
        // address unless the test calls fakeHostResolution() with other answers.
        $this->fakeHostResolution();
    }

    /**
     * Make the scrapers' URL guard resolve hostnames from a fixed map.
     *
     * @param  array<string, array<int, string>>  $answers  Hostname to IP addresses.
     * @param  array<int, string>  $default  Addresses for a hostname not in $answers.
     */
    protected function fakeHostResolution(array $answers = [], array $default = ['93.184.216.34']): void
    {
        $this->app->instance(HostResolver::class, new class($answers, $default) extends HostResolver
        {
            /**
             * @param  array<string, array<int, string>>  $answers
             * @param  array<int, string>  $default
             */
            public function __construct(protected array $answers, protected array $default) {}

            public function resolve(string $host): array
            {
                return $this->answers[$host] ?? $this->default;
            }
        });
    }
}
