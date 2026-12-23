<?php

namespace Tests\Feature\Migrations;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TrackInitializationCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_remains_unfinished(): void
    {
        Schema::dropIfExists('initialization_state');

        $this->runMigration();

        $this->assertDatabaseHas('initialization_state', ['id' => 1, 'completed' => false]);
    }

    public function test_legacy_install_with_existing_users_is_completed(): void
    {
        User::factory()->create();
        Schema::dropIfExists('initialization_state');

        $this->runMigration();

        $this->assertDatabaseHas('initialization_state', ['id' => 1, 'completed' => true]);
    }

    public function test_legacy_store_only_install_is_completed(): void
    {
        Store::factory()->create();
        Schema::dropIfExists('initialization_state');

        $this->runMigration();

        $this->assertDatabaseHas('initialization_state', ['id' => 1, 'completed' => true]);
    }

    public function test_interrupted_migration_can_be_retried(): void
    {
        Schema::dropIfExists('initialization_state');
        $this->runMigration();

        $this->runMigration();

        $this->assertSame(1, DB::table('initialization_state')->where('id', 1)->count());
    }

    public function test_existing_unfinished_marker_is_not_overwritten_by_store_creation(): void
    {
        Schema::dropIfExists('initialization_state');
        $this->runMigration();

        Store::factory()->create();
        $this->runMigration();

        $this->assertDatabaseHas('initialization_state', ['id' => 1, 'completed' => false]);
    }

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_23_000000_track_initialization_completion.php');
        $migration->up();
    }
}
