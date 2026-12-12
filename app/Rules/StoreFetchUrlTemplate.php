<?php

namespace App\Rules;

use App\Models\Store;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Validates a store's fetch URL template: an http or https address with the
 * `{url}` or `{raw_url}` placeholder. The host is not checked here; the scrapers
 * check the final address when they fetch it, so a private host still needs
 * SCRAPER_ALLOWED_PRIVATE_HOSTS or SCRAPER_ALLOW_PRIVATE_HOSTS.
 */
class StoreFetchUrlTemplate implements ValidationRule
{
    public const int MAX_LENGTH = 2048;

    /**
     * @return array<int, mixed>
     */
    public static function rules(): array
    {
        return ['nullable', 'string', 'max:'.self::MAX_LENGTH, new self];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        if (! is_string($value) || ! Str::contains($value, Store::FETCH_URL_PLACEHOLDERS)) {
            $fail(__('The :attribute must contain {url} or {raw_url}.'));

            return;
        }

        $example = str_replace(Store::FETCH_URL_PLACEHOLDERS, ['x', 'x'], trim($value));
        $parts = parse_url($example);

        if (! is_array($parts) || ! isset($parts['host']) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            $fail(__('The :attribute must be an http or https address.'));
        }
    }
}
