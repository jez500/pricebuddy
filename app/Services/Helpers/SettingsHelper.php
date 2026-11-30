<?php

namespace App\Services\Helpers;

use App\Settings\AppSettings;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Exceptions\MissingSettings;

class SettingsHelper
{
    public static ?array $settings = null;

    /**
     * True after the settings table is found. The table does not go away after
     * the migrations make it, so the check runs only until it passes. A false
     * result is not kept, because an install can run its migrations later.
     */
    protected static bool $hasSettingsTable = false;

    public static function getSettings(): array
    {
        try {
            return static::$settings ??
                (config('app.key') && static::hasSettingsTable()
                    ? AppSettings::new()->toArray()
                    : []
                );
        } catch (MissingSettings $e) {
            Log::error('Settings not fully configured: '.$e->getMessage());

            return [];
        } catch (Exception $e) {
            return [];
        }
    }

    protected static function hasSettingsTable(): bool
    {
        return static::$hasSettingsTable = static::$hasSettingsTable || Schema::hasTable('settings');
    }

    public static function getSetting(string $name, $default = null): mixed
    {
        try {
            return data_get(static::getSettings(), $name, $default);
        } catch (MissingSettings $e) {
            Log::error("Attempted to get missing setting: $name, you need to run the migrations");

            return $default;
        }
    }

    public static function setSetting(string $name, mixed $value): void
    {
        try {
            $settings = static::getSettings();
            data_set($settings, $name, $value);
            AppSettings::new()->fill($settings)->save();
            self::$settings = $settings;
        } catch (MissingSettings $e) {
            Log::error("Cannot set setting '$name': Settings not fully configured - ".$e->getMessage());
            throw $e;
        }
    }
}
