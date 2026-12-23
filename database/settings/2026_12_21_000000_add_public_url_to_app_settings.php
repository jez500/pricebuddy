<?php

use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $exists = DB::table('settings')
            ->where('group', 'app')
            ->where('name', 'public_url')
            ->exists();

        if (! $exists) {
            $this->migrator->add('app.public_url', '');
        }
    }

    public function down(): void
    {
        $this->migrator->delete('app.public_url');
    }
};
