<?php

namespace App\Services\Scrapers\Providers;

use App\Services\Scrapers\ProxiedWebScraperHttp;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Base for a proxy service: the HTTP scraper fetches the page through the proxy.
 */
abstract class ProxyProvider extends AbstractScraperProvider
{
    public function host(): string
    {
        return trim((string) $this->setting('host', ''));
    }

    public function port(): string
    {
        return trim((string) $this->setting('port', ''));
    }

    public function username(): ?string
    {
        $username = $this->setting('username');

        return is_string($username) && $username !== '' ? $username : null;
    }

    public function password(): ?string
    {
        $password = $this->setting('password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    /**
     * The proxy URL, `http://user:pass@host:port`, with the user and the password URL-encoded.
     */
    public function proxyUrl(): string
    {
        $credentials = '';

        if ($this->username() !== null) {
            $credentials = rawurlencode($this->username());
            $credentials .= $this->password() !== null ? ':'.rawurlencode($this->password()) : '';
            $credentials .= '@';
        }

        return 'http://'.$credentials.$this->host().':'.$this->port();
    }

    /**
     * False when the proxy intercepts TLS, so the certificate is not checked.
     */
    public function verifyTls(): bool
    {
        return (bool) $this->setting('verify_tls', true);
    }

    /**
     * A proxy bills by traffic, not by request.
     */
    public function isBilled(): bool
    {
        return false;
    }

    public function secretFields(): array
    {
        return ['password'];
    }

    public function isConfigured(): bool
    {
        return $this->host() !== '' && $this->port() !== '';
    }

    public function makeScraper(): WebScraperInterface
    {
        return new ProxiedWebScraperHttp($this->proxyUrl(), $this->verifyTls(), $this->password());
    }
}
