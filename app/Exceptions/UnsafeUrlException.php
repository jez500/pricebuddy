<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * PublicUrlGuard throws this when the server must not fetch a URL. The reason
 * is one of the REASON_* constants.
 */
class UnsafeUrlException extends RuntimeException
{
    public const string REASON_INVALID = 'invalid';

    public const string REASON_SCHEME = 'scheme';

    public const string REASON_BLOCKED = 'blocked';

    public const string REASON_UNRESOLVED = 'unresolved';

    public const string REASON_PROXY_UNTRUSTED = 'proxy_untrusted';

    public function __construct(public readonly string $reason, public readonly string $url)
    {
        parent::__construct(match ($reason) {
            self::REASON_SCHEME => 'URL must use the http or https scheme',
            self::REASON_BLOCKED => 'URL points to an internal or reserved host',
            self::REASON_UNRESOLVED => 'URL host could not be resolved',
            self::REASON_PROXY_UNTRUSTED => 'Proxy must enforce the target address check, see SCRAPER_TRUST_PROXY_TARGET_RESOLUTION',
            default => 'URL is not valid',
        });
    }
}
