<?php

namespace App\Services\Helpers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

class SecretSettingsHelper
{
    /**
     * Prepare a submitted secret for storage.
     *
     * A filled value that already decrypts is kept, a filled plain value is
     * encrypted, and a blank value keeps the stored ciphertext.
     */
    public static function prepareForSave(mixed $submitted, ?string $stored): ?string
    {
        if (blank($submitted)) {
            return $stored;
        }

        try {
            Crypt::decryptString($submitted);

            return $submitted;
        } catch (DecryptException) {
            return Crypt::encryptString($submitted);
        }
    }

    /**
     * Decrypt a stored secret, null when blank or undecryptable.
     */
    public static function decrypt(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            self::warnUndecryptable($value);

            return null;
        }
    }

    /**
     * Log that $value cannot be decrypted, once for each value in a request. A form
     * render reads the settings many times. once() tells the values apart by the
     * variables the closure uses, so it uses a hash of the value.
     */
    protected static function warnUndecryptable(string $value): void
    {
        $valueHash = hash('xxh128', $value);

        once(function () use ($valueHash): string {
            Log::warning('A stored secret setting could not be decrypted; check APP_KEY and the stored credentials.');

            return $valueHash;
        });
    }

    /**
     * Replace each secret in a text with a mask, in its raw and URL-encoded forms.
     * Longer variants are replaced first, so a short one does not leave a part behind.
     *
     * @param  array<int, string|null>  $secrets
     */
    public static function redact(string $text, array $secrets, string $mask = '[hidden]'): string
    {
        $variants = [];

        foreach ($secrets as $secret) {
            if ($secret !== null && $secret !== '') {
                $variants[] = $secret;
                $variants[] = rawurlencode($secret);
                $variants[] = urlencode($secret);
            }
        }

        $variants = array_values(array_unique($variants));
        usort($variants, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return str_replace($variants, $mask, $text);
    }
}
