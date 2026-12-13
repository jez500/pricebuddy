<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a proxy server address for a store, as passed to the HTTP scraper.
 *
 * Accepts an optional scheme (http, https, socks4, socks4a, socks5 or socks5h)
 * followed by a host and optional port, for example
 * `http://proxy.example.com:3128`, `socks5://127.0.0.1:1080` or a bare
 * `proxy.example.com:3128`, which the scraper treats as an http proxy. Userinfo
 * (`user:password@`) is allowed. Unlike a product URL the proxy may point at a
 * host on the user's own network, such as a local FlareProxy, so no public-host
 * check is made here.
 */
class ProxyUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid($value)) {
            $fail(__('The :attribute must be a valid proxy URL, for example http://proxy.example.com:3128 or socks5://proxy.example.com:1080.'));
        }
    }

    /**
     * Whether the value is a usable proxy address. An empty value is valid: it
     * means no proxy, and callers mark the field nullable.
     */
    public static function isValid(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        $value = trim($value);

        if ($value === '' || preg_match('/\s/', $value) === 1) {
            return false;
        }

        $parts = parse_url(str_contains($value, '://') ? $value : '//'.$value);

        if ($parts === false || empty($parts['host'])) {
            return false;
        }

        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https', 'socks4', 'socks4a', 'socks5', 'socks5h'], true)) {
            return false;
        }

        if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) {
            return false;
        }

        $path = $parts['path'] ?? '';

        return ($path === '' || $path === '/') && ! isset($parts['query']) && ! isset($parts['fragment']);
    }
}
