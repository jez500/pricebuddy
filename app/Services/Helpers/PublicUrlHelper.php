<?php

namespace App\Services\Helpers;

use App\Settings\AppSettings;
use Illuminate\Support\Facades\URL;

class PublicUrlHelper
{
    public static function to(string $path = ''): string
    {
        $publicUrl = AppSettings::new()->public_url;

        if ($publicUrl === '') {
            return $path === '' ? rtrim(URL::to('/'), '/') : URL::to($path);
        }

        $baseUrl = rtrim($publicUrl, '/');

        return $path === '' ? $baseUrl : $baseUrl.'/'.ltrim($path, '/');
    }
}


