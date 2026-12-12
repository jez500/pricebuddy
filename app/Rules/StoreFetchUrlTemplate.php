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

        // Stand-ins for the placeholders, so they can be found in each part of the address.
        $marked = str_replace(Store::FETCH_URL_PLACEHOLDERS, ['pbfetchurl', 'pbfetchrawurl'], trim($value));
        $parts = parse_url($marked);

        if (! is_array($parts) || ! isset($parts['host']) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            $fail(__('The :attribute must be an http or https address.'));

            return;
        }

        // In the scheme, host or port the product URL would make a different address for
        // each product, and a fragment is never sent: every product would read the same page.
        $where = fn (string $part): bool => Str::contains((string) ($parts[$part] ?? ''), ['pbfetchurl', 'pbfetchrawurl']);

        if ($where('host') || $where('user') || $where('pass') || $where('fragment') || ! ($where('path') || $where('query'))) {
            $fail(__('The :attribute must have {url} or {raw_url} in its path or query.'));

            return;
        }

        // With a real product URL the address must stay valid and keep its host.
        $sample = 'https://shop.example/item/123?a=1&b=2';
        $built = str_replace(Store::FETCH_URL_PLACEHOLDERS, [rawurlencode($sample), $sample], trim($value));
        $builtHost = parse_url($built, PHP_URL_HOST);

        if (! is_string($builtHost) || strtolower($builtHost) !== strtolower($parts['host'])) {
            $fail(__('The :attribute must have {url} or {raw_url} in its path or query.'));
        }
    }
}
