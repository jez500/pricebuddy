<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a proxy override sent with an API request. The caller may only
 * reuse a proxy that an operator has already configured for the store, so an
 * API token cannot point the server at an arbitrary proxy such as a loopback
 * address. A local proxy that the operator configured stays usable.
 */
class ConfiguredProxyUrl implements ValidationRule
{
    /**
     * @param  string|null  $configured  The proxy configured for the store, if any.
     */
    public function __construct(protected ?string $configured) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)
            || $this->configured === null
            || self::normalise($value) !== self::normalise($this->configured)) {
            $fail(__('The :attribute must match the proxy configured on the store.'));
        }
    }

    /**
     * Normalise a proxy address the way the HTTP scraper does: a bare
     * `host:port` is treated as an http proxy.
     */
    protected static function normalise(string $proxy): string
    {
        $proxy = trim($proxy);

        return preg_match('#^[a-z][a-z0-9+.-]*://#i', $proxy) === 1 ? $proxy : 'http://'.$proxy;
    }
}
