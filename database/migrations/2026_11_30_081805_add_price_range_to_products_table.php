<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The price range a check must fall in. A check that finds a price outside
     * it saves no price and counts as failed. Null means no limit.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->float('ignore_price_below')->nullable()->after('notify_percent');
            $table->float('ignore_price_above')->nullable()->after('ignore_price_below');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['ignore_price_below', 'ignore_price_above']);
        });
    }
};
