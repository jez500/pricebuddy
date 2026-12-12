<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;

/**
 * Decides if the server may fetch a URL. It refuses non-http schemes and hosts
 * that are internal, loopback, link-local or otherwise reserved, including
 * hostnames that resolve to such addresses. This guards the scrapers against
 * SSRF, for example cloud metadata at 169.254.169.254.
 *
 * Set SCRAPER_ALLOW_PRIVATE_HOSTS=true to let the scrapers reach private hosts,
 * or list a few trusted ones in SCRAPER_ALLOWED_PRIVATE_HOSTS (host or host:port).
 */
class PublicUrlGuard
{
    /**
     * IPv4 ranges that must never be reached server-side.
     *
     * @var array<int, string>
     */
    protected array $blockedIpv4 = [
        '0.0.0.0/8',        // "this" network
        '10.0.0.0/8',       // RFC1918 private
        '100.64.0.0/10',    // RFC6598 carrier-grade NAT
        '127.0.0.0/8',      // loopback
        '169.254.0.0/16',   // RFC3927 link-local (incl. cloud metadata)
        '172.16.0.0/12',    // RFC1918 private
        '192.0.0.0/24',     // IETF protocol assignments
        '192.0.2.0/24',     // TEST-NET-1
        '192.88.99.0/24',   // 6to4 relay anycast
        '192.168.0.0/16',   // RFC1918 private
        '198.18.0.0/15',    // benchmarking
        '198.51.100.0/24',  // TEST-NET-2
        '203.0.113.0/24',   // TEST-NET-3
        '224.0.0.0/4',      // multicast
        '240.0.0.0/4',      // reserved
        '255.255.255.255/32', // broadcast
    ];

    /**
     * IPv6 ranges that must never be reached server-side.
     *
     * @var array<int, string>
     */
    protected array $blockedIpv6 = [
        '::1/128',      // loopback
        '::/128',       // unspecified
        '64:ff9b::/96', // NAT64
        '100::/64',     // discard-only
        '2001:db8::/32', // documentation
        'fc00::/7',     // unique local address
        'fe80::/10',    // link-local
        'ff00::/8',     // multicast
    ];

    public function __construct(protected HostResolver $resolver) {}

    /**
     * True when the config lets the scrapers reach private and reserved hosts.
     */
    public function allowsPrivateHosts(): bool
    {
        return (bool) config('price_buddy.allow_private_scrape_hosts', false);
    }

    /**
     * Split a comma separated list of hosts, such as `aliexpress-api:5005,10.0.0.8`.
     *
     * @return array<int, string>
     */
    public static function parseHostList(?string $value): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $value)),
            fn (string $host): bool => $host !== '',
        ));
    }

    /**
     * True when the URL's host is in SCRAPER_ALLOWED_PRIVATE_HOSTS. An entry with a
     * port matches only that port; an entry without a port matches any port.
     */
    public function isAllowedPrivateHost(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return false;
        }

        $host = $this->normaliseHost($parts['host']);
        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'https' ? 443 : 80);

        foreach ((array) config('price_buddy.allowed_private_scrape_hosts', []) as $entry) {
            $entry = strtolower(trim((string) $entry));

            if ($entry === '') {
                continue;
            }

            $entryParts = parse_url('http://'.$entry);
            $entryHost = is_array($entryParts) && isset($entryParts['host']) ? $this->normaliseHost($entryParts['host']) : '';

            if ($entryHost === $host && (! isset($entryParts['port']) || (int) $entryParts['port'] === (int) $port)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check that the server may fetch the URL.
     *
     * @param  bool  $allowListedHosts  Let the hosts of SCRAPER_ALLOWED_PRIVATE_HOSTS through.
     *                                  Only for callers that check every redirect hop
     *                                  themselves, see GuardedWebScraperApi.
     * @return array<int, string> The public IP addresses the host resolves to. The caller
     *                            connects only to these, so a second DNS answer cannot
     *                            send the request to an internal host. The array is empty
     *                            when private hosts are allowed.
     *
     * @throws UnsafeUrlException
     */
    public function assertPublic(string $url, bool $allowListedHosts = true): array
    {
        $parts = trim($url) === '' ? false : parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_INVALID, $url);
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_SCHEME, $url);
        }

        if ($this->allowsPrivateHosts() || ($allowListedHosts && $this->isAllowedPrivateHost($url))) {
            return [];
        }

        $host = $this->normaliseHost($parts['host']);

        if ($host === '' || $this->isBlockedHostname($host)) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_BLOCKED, $url);
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver->resolve($host);

        if ($ips === []) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_UNRESOLVED, $url);
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeUrlException(UnsafeUrlException::REASON_BLOCKED, $url);
            }
        }

        return $ips;
    }

    /**
     * Build the cURL options that make the request connect to an IP address the
     * guard checked, instead of a fresh DNS answer. Without this, a host with a
     * short DNS TTL could pass the check and then resolve to an internal address.
     *
     * @param  array<int, string>  $ips  The addresses that assertPublic() returned.
     * @return array<string, mixed> Guzzle request options.
     */
    public function pinnedRequestOptions(string $url, array $ips): array
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';

        if ($ips === [] || $host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return [];
        }

        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'https' ? 443 : 80);
        $ip = $ips[0];
        $address = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$ip.']' : $ip;

        return ['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$address]]];
    }

    /**
     * Lowercase, strip IPv6 brackets, and convert IDN/punycode to ASCII so
     * unicode variants of blocked hosts cannot bypass the checks.
     */
    protected function normaliseHost(string $host): string
    {
        $host = strtolower(trim($host, '[]'));

        if ($host !== '' && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host);

            if (is_string($ascii) && $ascii !== '') {
                $host = $ascii;
            }
        }

        return $host;
    }

    protected function isBlockedHostname(string $host): bool
    {
        return $host === 'localhost' || str_ends_with($host, '.localhost');
    }

    protected function isPublicIp(string $ip): bool
    {
        $ip = $this->unwrapMappedIpv4($ip);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach ($this->blockedIpv4 as $cidr) {
                if ($this->ipInCidr($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            foreach ($this->blockedIpv6 as $cidr) {
                if ($this->ipInCidr($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * Convert an IPv4-mapped IPv6 address (::ffff:1.2.3.4) to its IPv4 form so it
     * is checked against the IPv4 block list.
     */
    protected function unwrapMappedIpv4(string $ip): string
    {
        if (stripos($ip, '::ffff:') === 0) {
            $tail = substr($ip, 7);

            if (filter_var($tail, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $tail;
            }

            $packed = @inet_pton($ip);

            if ($packed !== false && strlen($packed) === 16) {
                return inet_ntop(substr($packed, 12));
            }
        }

        return $ip;
    }

    protected function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $bits = (int) $bits;

        $ipPacked = @inet_pton($ip);
        $subnetPacked = @inet_pton($subnet);

        if ($ipPacked === false || $subnetPacked === false || strlen($ipPacked) !== strlen($subnetPacked)) {
            return false;
        }

        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($bytes > 0 && strncmp($ipPacked, $subnetPacked, $bytes) !== 0) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = chr(0xFF << (8 - $remainder) & 0xFF);

        return (ord($ipPacked[$bytes]) & ord($mask)) === (ord($subnetPacked[$bytes]) & ord($mask));
    }
}
