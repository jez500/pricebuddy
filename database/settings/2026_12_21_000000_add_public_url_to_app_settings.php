<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;
use Illuminate\Support\Facades\DB;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('app.public_url', '');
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
