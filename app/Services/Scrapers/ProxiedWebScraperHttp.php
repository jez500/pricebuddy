<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Helpers\SecretSettingsHelper;
use Exception;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * The HTTP scraper, sending each request through a proxy.
 *
 * PublicUrlGuard still checks the target URL and each redirect. The connection
 * is not pinned to the checked address, because the proxy resolves the host.
 *
 * The proxy password never appears in an error message or a log entry.
 */
class ProxiedWebScraperHttp extends Utf8WebScraperHttp
{
    /**
     * @param  string  $proxyUrl  The proxy URL, with the URL-encoded user and password.
     * @param  string|null  $proxyPassword  The plain password, to remove it from error messages.
     */
    public function __construct(
        protected string $proxyUrl,
        protected bool $verifyTls = true,
        protected ?string $proxyPassword = null,
    ) {
        parent::__construct();
    }

    /**
     * @throws UnsafeUrlException
     */
    protected function fetch(): Response
    {
        try {
            return parent::fetch();
        } catch (UnsafeUrlException $e) {
            throw $e;
        } catch (Exception $e) {
            // Not chained: the previous exception holds the unmasked message.
            throw new RuntimeException($this->hideSecrets($e->getMessage()), (int) $e->getCode());
        }
    }

    protected function requestOptions(string $url, array $ips): array
    {
        return [
            'proxy' => $this->proxyUrl,
            'verify' => $this->verifyTls,
        ];
    }

    protected function hideSecrets(string $text): string
    {
        $secrets = [$this->proxyPassword];
        $user = parse_url($this->proxyUrl, PHP_URL_USER);

        if (is_string($user) && $this->proxyPassword !== null && $this->proxyPassword !== '') {
            $secrets[] = base64_encode(rawurldecode($user).':'.$this->proxyPassword);
        }

        return SecretSettingsHelper::redact($text, $secrets, '***');
    }
}
