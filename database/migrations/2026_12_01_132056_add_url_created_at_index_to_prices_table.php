<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The price history reads the prices of one listing in time order, for example
     * to find the price before a row. Without this index, each read scans the table.
     */
    public function up(): void
    {
        Schema::table('prices', function (Blueprint $table): void {
            $table->index(['url_id', 'created_at', 'id'], 'prices_url_id_created_at_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('prices', function (Blueprint $table): void {
            $table->dropIndex('prices_url_id_created_at_id_index');
        });
    }
};
