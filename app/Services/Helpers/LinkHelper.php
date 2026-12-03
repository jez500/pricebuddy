<?php

namespace App\Services\Helpers;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class LinkHelper
{
    /**
     * An escaped link to an external URL that opens in a new tab. A URL that is not
     * http or https, such as javascript:, shows as escaped text without a link.
     */
    public static function externalLink(string $url, int $limit = 80): HtmlString
    {
        $text = e(Str::limit($url, $limit));

        if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return new HtmlString($text);
        }

        return new HtmlString('<a href="'.e($url).'" title="'.e($url).'" target="_blank" rel="noopener noreferrer">'.$text.'</a>');
    }
}
