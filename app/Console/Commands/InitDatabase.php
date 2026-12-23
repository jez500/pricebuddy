<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InitDatabase extends Command
{
    const COMMAND = 'buddy:init-db';

    /**
     * The admin password that older docker-compose.yml files set.
     */
    protected const string PUBLISHED_DEFAULT_PASSWORD = 'admin';

    /**
     * The name and signature of the console command.
     */
    protected $signature = self::COMMAND;

    /**
     * The console command description.
     */
    protected $description = 'Initialize the database';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        try {
            DB::connection()->getPdo();
            $hasTables = Schema::hasTable('migrations');
        } catch (Exception $e) {
            $this->getOutput()->error('Database connection failed, check environment settings');

            return self::FAILURE;
        }

        if ($hasTables) {
            $this->getOutput()->info('Database already initialized');

            $migrationExitCode = self::SUCCESS;

            $this->components->task('Applying database updates', function () use (&$migrationExitCode) {
                $migrationExitCode = $this->callSilent('migrate', ['--force' => true]);

                return $migrationExitCode === self::SUCCESS;
            });

            if ($migrationExitCode !== self::SUCCESS) {
                $this->components->error('Database migrations failed.');

                return self::FAILURE;
            }

            // @todo sync stores?
        } else {
            $this->getOutput()->info('Database exists, but not initialized');

            $migrationExitCode = self::SUCCESS;
            $this->components->task('Setting up the database', function () use (&$migrationExitCode) {
                $migrationExitCode = $this->callSilent('migrate:fresh', ['--force' => true]);

                return $migrationExitCode === self::SUCCESS;
            });

            if ($migrationExitCode !== self::SUCCESS) {
                $this->components->error('Database migrations failed.');

                return self::FAILURE;
            }

            // @pun-ignore-next-line analyse/laravel/no-env-outside-config
            $storeCountry = env('DEFAULT_STORES_COUNTRY', 'all');
            $this->components->task('Creating stores for country: '.$storeCountry, fn () => $this
                ->callSilent(CreateStores::COMMAND, ['country' => $storeCountry])
            );

            // @pun-ignore-next-line analyse/laravel/no-env-outside-config
            $email = env('APP_USER_EMAIL');
            if ($email) {
                // @pun-ignore-next-line analyse/laravel/no-env-outside-config
                $pass = self::initialPassword(env('APP_USER_PASSWORD'));
                $this->line('Creating new user with email: '.$email.' and password: '.$pass);
                // @pun-ignore-next-line analyse/laravel/no-env-outside-config
                $name = env('APP_USER_NAME', 'Admin');
                $this->components->task('Creating the default user', fn () => $this
                    ->createDefaultUser($name, $email, $pass)->exists
                );
            }
        }

        $this->getOutput()->success('Database init complete');

        return self::SUCCESS;
    }

    /**
     * The password for the first user. A missing password, or the default that older
     * docker-compose.yml files published (`admin`), is replaced with a random one.
     * The command prints it once, in the container log.
     */
    public static function initialPassword(mixed $configured): string
    {
        $configured = (string) $configured;
        // Trim only to compare. A chosen password is used exactly as set.
        $trimmed = trim($configured);

        if ($trimmed === '' || strtolower($trimmed) === self::PUBLISHED_DEFAULT_PASSWORD) {
            return Str::password(24, symbols: false);
        }

        return $configured;
    }

    /**
     * Create the initial user for a fresh install.
     *
     * The first user of an install must be an Admin so they can access
     * admin-only features (e.g. the Settings menu). The `role` column
     * defaults to "user", so it is set explicitly here rather than relying
     * on `make:filament-user`, which never sets a role.
     */
    protected function createDefaultUser(string $name, string $email, string $password): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => Role::Admin,
        ]);
    }
}
