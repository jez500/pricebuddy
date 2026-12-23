<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $alreadyInitialized = (Schema::hasTable('users') && DB::table('users')->exists())
            || (Schema::hasTable('stores') && DB::table('stores')->exists())
            || (Schema::hasTable('products') && DB::table('products')->exists());

        if (! Schema::hasTable('initialization_state')) {
            Schema::create('initialization_state', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->boolean('completed')->default(false);
            });
        }

        DB::table('initialization_state')->updateOrInsert(
            ['id' => 1],
            ['completed' => $alreadyInitialized],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('initialization_state');
    }
};

