<?php

namespace App\Rules;

use App\Exceptions\UnsafeUrlException;
use App\Services\Scrapers\PublicUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a URL is a publicly reachable http/https target and not an
 * internal, loopback, link-local or otherwise reserved host. PublicUrlGuard does
 * the check. The scrapers run the same check again when they fetch the URL.
 */
class PublicHttpUrl implements ValidationRule
{
    /**
     * @param  ?bool  $allowPrivateHosts  Null uses the scraper setting. False always refuses private hosts.
     */
    public function __construct(protected ?bool $allowPrivateHosts = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('The :attribute must be a valid URL.'));

            return;
        }

        try {
            resolve(PublicUrlGuard::class)->assertPublic($value, $this->allowPrivateHosts);
        } catch (UnsafeUrlException $e) {
            $fail(self::message($e));
        }
    }

    /**
     * The translated validation message for a refused URL.
     */
    public static function message(UnsafeUrlException $exception): string
    {
        return match ($exception->reason) {
            UnsafeUrlException::REASON_SCHEME => __('The :attribute must use the http or https scheme.'),
            UnsafeUrlException::REASON_BLOCKED => __('The :attribute must not point to an internal or reserved host.'),
            UnsafeUrlException::REASON_UNRESOLVED => __('The :attribute host could not be resolved.'),
            default => __('The :attribute must be a valid URL.'),
        };
    }
}
