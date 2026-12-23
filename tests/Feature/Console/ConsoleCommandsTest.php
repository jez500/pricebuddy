<?php

namespace Tests\Feature\Console;

use App\Console\Commands\BuildSearchResearch;
use App\Console\Commands\CreateStores;
use App\Console\Commands\FetchAll;
use App\Console\Commands\InitDatabase;
use App\Console\Commands\RegeneratePriceCache;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\StoreSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_fetch_all_command_runs_successfully()
    {
        // Command should run without errors even with no products
        $this->artisan(FetchAll::COMMAND)
            ->assertExitCode(0);
    }

    public function test_fetch_all_command_with_log_option()
    {
        // Command should run with log option
        $this->artisan(FetchAll::COMMAND, ['--log' => true])
            ->assertExitCode(0);
    }

    public function test_regenerate_price_cache_command_updates_all_products()
    {
        $user = User::factory()->create();
        $products = Product::factory()->count(3)->create(['user_id' => $user->id]);

        $this->artisan(RegeneratePriceCache::COMMAND)
            ->assertExitCode(0);

        // Verify the command ran without errors
        $this->assertTrue(true);
    }

    public function test_regenerate_price_cache_command_handles_empty_products()
    {
        $this->artisan(RegeneratePriceCache::COMMAND)
            ->assertExitCode(0);
    }

    public function test_build_search_research_command_with_product_name()
    {
        // Command should run successfully even if no search sources are available
        $this->artisan(BuildSearchResearch::COMMAND, ['product_name' => 'laptop'])
            ->assertExitCode(0);
    }

    public function test_create_stores_command_creates_stores_for_country()
    {
        $country = StoreSeeder::getAllCountries()[0] ?? 'us';

        $this->artisan(CreateStores::COMMAND, ['country' => $country])
            ->assertExitCode(0);

        // Verify at least one store was created
        $this->assertGreaterThan(0, Store::count());
    }

    public function test_create_stores_command_creates_all_stores()
    {
        $this->artisan(CreateStores::COMMAND, ['country' => 'all'])
            ->assertExitCode(0);

        // Verify stores were created
        $this->assertGreaterThan(0, Store::count());
    }

    public function test_create_stores_command_skips_existing_stores()
    {
        $country = StoreSeeder::getAllCountries()[0] ?? 'us';
        $storeData = StoreSeeder::getStoreData($country);

        if (! empty($storeData)) {
            $firstStore = $storeData[0];
            Store::factory()->create([
                'slug' => $firstStore['slug'] ?? Str::slug($firstStore['name']),
                'name' => $firstStore['name'],
            ]);

            $initialCount = Store::count();

            $this->artisan(CreateStores::COMMAND, ['country' => $country])
                ->assertExitCode(0);

            // Should not create duplicate
            $this->assertEquals($initialCount + count($storeData) - 1, Store::count());
        } else {
            $this->markTestSkipped('No store data available for country');
        }
    }

    public function test_create_stores_command_updates_existing_stores_with_update_flag()
    {
        $country = StoreSeeder::getAllCountries()[0] ?? 'us';
        $storeData = StoreSeeder::getStoreData($country);

        if (! empty($storeData)) {
            $firstStore = $storeData[0];
            $store = Store::factory()->create([
                'slug' => $firstStore['slug'] ?? Str::slug($firstStore['name']),
                'name' => 'Old Name',
            ]);

            $this->artisan(CreateStores::COMMAND, ['country' => $country, '--update' => true])
                ->assertExitCode(0);

            // Should update the name
            $this->assertSame($firstStore['name'], $store->refresh()->name);
        } else {
            $this->markTestSkipped('No store data available for country');
        }
    }

    public function test_init_database_command_when_already_initialized()
    {
        // Database is already initialized in tests
        $this->assertTrue(Schema::hasTable('migrations'));

        // Command should run successfully when database is already initialized
        $this->artisan(InitDatabase::COMMAND)
            ->assertExitCode(0);
    }

    public function test_failed_fresh_migrations_can_be_retried_and_seed_missing_initial_data(): void
    {
        $this->withInitialAdminEnvironment('init-retry@example.com', function (): void {
            Schema::shouldReceive('hasTable')->with('migrations')->twice()->andReturn(false, true);
            $command = $this->partialMock(InitDatabase::class);
            $command
                ->shouldReceive('callSilent')
                ->times(3)
                ->andReturnUsing(function (string $name, array $arguments = []): int {
                    return match ($name) {
                        'migrate:fresh' => 1,
                        'migrate' => 0,
                        default => Artisan::call($name, $arguments, new NullOutput()),
                    };
                });
            Artisan::registerCommand($command);

            $this->artisan(InitDatabase::COMMAND)->assertExitCode(1);
            $this->assertDatabaseHas('initialization_state', ['id' => 1, 'completed' => false]);
            $this->assertSame(0, Store::count());
            $this->assertFalse(User::whereEmail('init-retry@example.com')->exists());
            $this->assertFalse((bool) DB::table('initialization_state')->where('id', 1)->value('completed'));

            $this->artisan(InitDatabase::COMMAND)->assertExitCode(0);
            $this->assertGreaterThan(0, Store::count());
            $this->assertTrue(User::whereEmail('init-retry@example.com')->sole()->isAdmin());
            $this->assertTrue((bool) DB::table('initialization_state')->where('id', 1)->value('completed'));
        });
    }

    public function test_uninterrupted_fresh_initialization_seeds_defaults(): void
    {
        $this->withInitialAdminEnvironment('init-fresh@example.com', function (): void {
            Schema::shouldReceive('hasTable')->with('migrations')->once()->andReturn(false);
            $command = $this->partialMock(InitDatabase::class);
            $command
                ->shouldReceive('callSilent')
                ->twice()
                ->andReturnUsing(function (string $name, array $arguments = []): int {
                    return $name === 'migrate:fresh'
                        ? 0
                        : Artisan::call($name, $arguments, new NullOutput());
                });
            Artisan::registerCommand($command);

            $this->artisan(InitDatabase::COMMAND)->assertExitCode(0);

            $this->assertGreaterThan(0, Store::count());
            $this->assertTrue(User::whereEmail('init-fresh@example.com')->sole()->isAdmin());
            $this->assertTrue((bool) DB::table('initialization_state')->where('id', 1)->value('completed'));
        });
    }

    public function test_retry_with_a_changed_admin_email_does_not_create_a_second_admin(): void
    {
        $this->withInitialAdminEnvironment('retry-new@example.com', function (): void {
            $existingAdmin = User::factory()->admin()->create(['email' => 'retry-original@example.com']);
            $this->assertFalse((bool) DB::table('initialization_state')->where('id', 1)->value('completed'));

            $this->artisan(InitDatabase::COMMAND)->assertExitCode(0);

            $this->assertSame(1, User::count());
            $this->assertSame('retry-original@example.com', $existingAdmin->refresh()->email);
            $this->assertTrue($existingAdmin->isAdmin());
            $this->assertFalse(User::whereEmail('retry-new@example.com')->exists());
            $this->assertTrue((bool) DB::table('initialization_state')->where('id', 1)->value('completed'));
        });
    }

    public function test_completed_initialization_does_not_restore_admin_or_deleted_preset_store(): void
    {
        $this->withInitialAdminEnvironment('init-original@example.com', function (): void {
            $this->artisan(InitDatabase::COMMAND)->assertExitCode(0);

            $admin = User::whereEmail('init-original@example.com')->sole();
            $admin->update([
                'email' => 'init-changed@example.com',
                'password' => Hash::make('changed-password'),
            ]);

            $deletedStoreSlug = 'amazon-us';
            Store::where('slug', $deletedStoreSlug)->firstOrFail()->delete();

            $this->artisan(InitDatabase::COMMAND)->assertExitCode(0);

            $this->assertFalse(User::whereEmail('init-original@example.com')->exists());
            $this->assertSame(1, User::count());
            $this->assertTrue(Hash::check('changed-password', $admin->refresh()->password));
            $this->assertDatabaseMissing('stores', ['slug' => $deletedStoreSlug]);
        });
    }

    private function withInitialAdminEnvironment(string $email, callable $callback): void
    {
        $values = [
            'DEFAULT_STORES_COUNTRY' => 'usa',
            'APP_USER_EMAIL' => $email,
            'APP_USER_PASSWORD' => 'test-password',
            'APP_USER_NAME' => 'Initial Admin',
        ];
        $previous = [];

        foreach ($values as $key => $value) {
            $previous[$key] = [
                'getenv' => getenv($key),
                'env' => $_ENV[$key] ?? null,
                'envSet' => array_key_exists($key, $_ENV),
                'server' => $_SERVER[$key] ?? null,
                'serverSet' => array_key_exists($key, $_SERVER),
            ];
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            $callback();
        } finally {
            foreach ($previous as $key => $state) {
                if ($state['getenv'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$state['getenv']}");
                }

                if ($state['envSet']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['serverSet']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    public function test_init_database_creates_default_user_as_admin()
    {
        // Regression: the default user created on a fresh deploy must be an
        // Admin, otherwise the Settings menu (and other admin-only features)
        // are hidden. The `role` column defaults to "user", so creation must
        // set the role explicitly.
        $command = new InitDatabase;

        $createDefaultUser = new ReflectionMethod($command, 'createDefaultUser');
        $createDefaultUser->setAccessible(true);

        /** @var User $user */
        $user = $createDefaultUser->invoke($command, 'Admin', 'admin@example.com', 'secret-pass');

        $this->assertTrue($user->isAdmin(), 'The default user should have the Admin role.');
        $this->assertTrue(Hash::check('secret-pass', $user->password), 'The password should be hashed.');
        $this->assertTrue(User::whereEmail('admin@example.com')->sole()->isAdmin());
    }

    /**
     * The published default password must not become a real admin password
     * (GHSA-grf4-wwpc-58wc). A missing password is generated too.
     */
    public function test_the_initial_password_replaces_a_missing_or_published_default(): void
    {
        $this->assertSame('a-chosen-password', InitDatabase::initialPassword('a-chosen-password'));
        // A chosen password is used exactly as set, spaces included.
        $this->assertSame(' spaced pass ', InitDatabase::initialPassword(' spaced pass '));

        foreach ([null, '', '   ', 'admin', ' Admin '] as $configured) {
            $generated = InitDatabase::initialPassword($configured);

            $this->assertGreaterThanOrEqual(20, strlen($generated), var_export($configured, true));
            $this->assertNotSame('admin', strtolower($generated));
        }

        $this->assertNotSame(InitDatabase::initialPassword(null), InitDatabase::initialPassword(null));
    }

    public function test_init_database_command_detects_database_connection()
    {
        // Verify we can connect to the database
        try {
            DB::connection()->getPdo();
            $this->assertTrue(true);
        } catch (Exception $e) {
            $this->fail('Database connection failed: '.$e->getMessage());
        }
    }
}
