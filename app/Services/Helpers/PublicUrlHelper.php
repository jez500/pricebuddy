<?php

namespace App\Services\Helpers;

use App\Settings\AppSettings;

class PublicUrlHelper
{
    public static function to(string $path = '', ?string $publicUrl = null): string
    {
        $publicUrl ??= AppSettings::new()->public_url;

        $baseUrl = rtrim($publicUrl !== '' ? $publicUrl : (string) config('app.url'), '/');

        return $path === '' ? $baseUrl : $baseUrl.'/'.ltrim($path, '/');
    }
}
