<?php

namespace App\Services\Scrapers;

/**
 * Resolves a hostname to its IP addresses. PublicUrlGuard uses it, and tests
 * swap it in the container so that no test does a real DNS lookup.
 */
class HostResolver
{
    /**
     * Resolve a hostname to its A and AAAA records.
     *
     * @return array<int, string>
     */
    public function resolve(string $host): array
    {
        $ips = [];

        foreach (gethostbynamel($host) ?: [] as $ip) {
            $ips[] = $ip;
        }

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
