<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record when each listing was last checked, if that check failed, and why.
     * Null means no check has been recorded yet.
     */
    public function up(): void
    {
        Schema::table('urls', function (Blueprint $table): void {
            $table->timestamp('last_checked_at')->nullable()->after('ignore_shipping');
            $table->boolean('last_check_failed')->nullable()->after('last_checked_at');
            $table->string('last_check_reason', 32)->nullable()->after('last_check_failed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('urls', function (Blueprint $table): void {
            $table->dropColumn(['last_checked_at', 'last_check_failed', 'last_check_reason']);
        });
    }
};
