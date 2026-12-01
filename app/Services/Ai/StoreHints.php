<?php

namespace App\Services\Ai;

use Illuminate\Support\Str;

/**
 * Short plain-text hints about a store for the AI prompts, for example "the first
 * price is the current price, the second is the old price".
 *
 * A user writes the hints in the store settings. The page HTML is untrusted, but the
 * hints are not, so they go into the instructions and not into the prompt.
 */
class StoreHints
{
    public const int MAX_LENGTH = 1000;

    /**
     * The hints as plain trimmed text, or null when nothing is left.
     */
    public static function clean(mixed $hints): ?string
    {
        if (! is_string($hints)) {
            return null;
        }

        $text = trim(strip_tags($hints));

        return $text === '' ? null : Str::limit($text, self::MAX_LENGTH, '');
    }

    /**
     * The instructions section for the hints, or an empty string without hints.
     */
    public static function forPrompt(?string $hints): string
    {
        $hints = self::clean($hints);

        if ($hints === null) {
            return '';
        }

        return "\n\nStore hints from the PriceBuddy user. Follow them when they apply to this page:\n".$hints;
    }
}
