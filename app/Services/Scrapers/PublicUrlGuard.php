<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;

/**
 * Decides if the server may fetch a URL. It refuses non-http schemes and hosts
 * that are internal, loopback, link-local or otherwise reserved, including
 * hostnames that resolve to such addresses. This guards the scrapers against
 * SSRF, for example cloud metadata at 169.254.169.254.
 *
 * Set SCRAPER_ALLOW_PRIVATE_HOSTS=true to let the scrapers reach private hosts.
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
     * Check that the server may fetch the URL.
     *
     * @return array<int, string> The public IP addresses the host resolves to. The caller
     *                            connects only to these, so a second DNS answer cannot
     *                            send the request to an internal host. The array is empty
     *                            when private hosts are allowed.
     *
     * @throws UnsafeUrlException
     */
    public function assertPublic(string $url): array
    {
        $parts = trim($url) === '' ? false : parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_INVALID, $url);
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new UnsafeUrlException(UnsafeUrlException::REASON_SCHEME, $url);
        }

        if ($this->allowsPrivateHosts()) {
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
     * Whether the host is one the scrapers may reach: not an internal, loopback,
     * link-local or reserved address. A hostname must resolve, and every address
     * it resolves to must be public. Unlike assertPublic() this returns a boolean
     * and does not look at a scheme.
     */
    public function hostIsPublic(string $host): bool
    {
        return $this->hostPublicIps($host) !== [];
    }

    /**
     * The public IP addresses a host resolves to, or an empty array when the
     * host is empty, a blocked hostname, does not resolve, or resolves to any
     * internal, loopback, link-local or reserved address. Returning the
     * addresses lets callers pin a connection to a checked address instead
     * of letting a second DNS answer send it elsewhere.
     *
     * @return array<int, string>
     */
    public function hostPublicIps(string $host): array
    {
        $host = $this->normaliseHost($host);

        if ($host === '' || $this->isBlockedHostname($host)) {
            return [];
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver->resolve($host);

        if ($ips === []) {
            return [];
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return [];
            }
        }

        return $ips;
    }

    /**
     * The IP addresses a host resolves to, without a public/private check.
     * An IP literal resolves to itself. Callers use this for a host they
     * already trust (for example an operator-allowed proxy endpoint), so
     * they can pin the connection to the address resolved here.
     *
     * @return array<int, string>
     */
    public function resolveHostIps(string $host): array
    {
        $host = $this->normaliseHost($host);

        if ($host === '') {
            return [];
        }

        return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver->resolve($host);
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
     * Build the cURL options that make the connection to a proxy endpoint use
     * an address that was checked here, instead of a fresh DNS answer for the
     * proxy hostname. Without this a proxy hostname could resolve to a public
     * address at check time and to an internal service at connect time. An IP
     * literal proxy needs no pinning: it is already the address that was checked.
     *
     * @param  array<int, string>  $ips  The addresses the proxy host resolved to when checked.
     * @return array<string, mixed> Guzzle request options.
     */
    public function pinnedProxyRequestOptions(string $proxy, array $ips): array
    {
        $parts = parse_url($proxy);
        $host = is_array($parts) ? $this->normaliseHost((string) ($parts['host'] ?? '')) : '';

        if ($ips === [] || $host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return [];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $defaultPort = match ($scheme) {
            'https' => 443,
            'socks4', 'socks4a', 'socks5', 'socks5h' => 1080,
            default => 80,
        };
        $port = $parts['port'] ?? $defaultPort;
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
     * Convert an IPv4-mapped IPv6 address to its IPv4 form so it is checked
     * against the IPv4 block list. Mapped addresses may be spelled in many
     * textual forms (::ffff:127.0.0.1, ::ffff:7f00:1 or the fully expanded
     * 0:0:0:0:0:ffff:7f00:1), so the prefix is recognised in the packed
     * bytes: 80 bits of zero followed by 16 bits of one.
     */
    protected function unwrapMappedIpv4(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        if (substr($packed, 0, 10) === str_repeat("\0", 10) && substr($packed, 10, 2) === "\xff\xff") {
            $ipv4 = inet_ntop(substr($packed, 12));

            if (is_string($ipv4) && $ipv4 !== '') {
                return $ipv4;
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
