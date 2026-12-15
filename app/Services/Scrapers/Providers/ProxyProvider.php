<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;
use App\Services\Scrapers\ProxiedWebScraperHttp;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Base for a proxy service: the HTTP scraper fetches the page through the proxy.
 */
abstract class ProxyProvider extends AbstractScraperProvider
{
    public function host(): string
    {
        return self::normaliseHost((string) $this->setting('host', ''));
    }

    /**
     * The host as the proxy URL needs it: without a scheme or a trailing slash,
     * and an IPv6 address in brackets.
     */
    public static function normaliseHost(string $host): string
    {
        $host = (string) preg_replace('~^[a-z][a-z0-9+.-]*://~i', '', trim($host));
        $host = rtrim($host, '/');
        $ip = trim($host, '[]');

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$ip.']' : $host;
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
        // Only an explicit off turns the check off. A missing or null value keeps it on.
        return $this->setting('verify_tls') !== false;
    }

    /**
     * A proxy bills by traffic, not by request.
     */
    public function isBilled(): bool
    {
        return false;
    }

    protected function kind(): ScraperProviderKind
    {
        return ScraperProviderKind::Proxy;
    }

    protected function cost(): ScraperProviderCost
    {
        return ScraperProviderCost::SelfHosted;
    }

    protected function monogram(): string
    {
        return 'PX';
    }

    protected function colour(): string
    {
        return '#475467';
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
