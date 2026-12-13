<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * Decides whether a URL may be fetched by the crawler: http(s) on the default ports, and a host that
 * resolves only to public IP addresses. Blocks SSRF into the installation's own network (cloud metadata,
 * the database, Redis, internal admin pages), also after redirects.
 */
final class PublicUrl
{
    /** @var Closure(string): list<string> */
    private readonly Closure $resolver;

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  host name → IP addresses (injectable for tests)
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            $ips = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }

            return $ips;
        };
    }

    /**
     * Returns the IP address to connect to, or null when the URL must not be fetched.
     */
    public function resolve(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $port = $parts['port'] ?? null;

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if ($port !== null && ! in_array($port, [80, 443], true)) {
            return null;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            return null;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return null;
            }
        }

        return $ips[0];
    }

    public function allows(string $url): bool
    {
        return $this->resolve($url) !== null;
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return self::isPublicIpv4($packed);
        }

        // IPv6 forms that carry an IPv4 address reach that IPv4 host: check the embedded address instead.
        $embedded = match (true) {
            str_starts_with($packed, str_repeat("\0", 10)."\xff\xff") => substr($packed, 12, 4), // ::ffff:0:0/96 (mapped)
            str_starts_with($packed, str_repeat("\0", 12)) => substr($packed, 12, 4),              // ::/96 (compatible, ::1)
            str_starts_with($packed, "\x00\x64\xff\x9b") => substr($packed, 12, 4),               // 64:ff9b::/96 and /48 (NAT64)
            str_starts_with($packed, "\x20\x02") => substr($packed, 2, 4),                         // 2002::/16 (6to4)
            default => null,
        };
        if ($embedded !== null) {
            return self::isPublicIpv4($embedded);
        }

        foreach (self::BLOCKED_V6 as [$prefix, $bits]) {
            if (self::matchesPrefix($packed, (string) inet_pton($prefix), $bits)) {
                return false;
            }
        }

        return true;
    }

    /** IPv6 ranges that are not globally routable, or that tunnel to an address we cannot check. */
    private const BLOCKED_V6 = [
        ['::', 8],          // unspecified, loopback, other reserved
        ['100::', 64],      // discard
        ['2001::', 32],     // Teredo (embeds an obfuscated IPv4 address)
        ['2001:db8::', 32], // documentation
        ['fc00::', 7],      // unique local
        ['fe80::', 10],     // link-local
        ['fec0::', 10],     // site-local (deprecated)
        ['ff00::', 8],      // multicast
    ];

    /** IPv4 ranges that are not globally routable. */
    private const BLOCKED_V4 = [
        ['0.0.0.0', 8],         // "this" network
        ['10.0.0.0', 8],        // private
        ['100.64.0.0', 10],     // carrier-grade NAT
        ['127.0.0.0', 8],       // loopback
        ['169.254.0.0', 16],    // link-local, cloud metadata
        ['172.16.0.0', 12],     // private
        ['192.0.0.0', 24],      // IETF protocol assignments
        ['192.0.2.0', 24],      // documentation
        ['192.88.99.0', 24],    // 6to4 relay anycast
        ['192.168.0.0', 16],    // private
        ['198.18.0.0', 15],     // benchmarking
        ['198.51.100.0', 24],   // documentation
        ['203.0.113.0', 24],    // documentation
        ['224.0.0.0', 4],       // multicast
        ['240.0.0.0', 4],       // reserved, broadcast
    ];

    private static function isPublicIpv4(string $packed): bool
    {
        foreach (self::BLOCKED_V4 as [$network, $bits]) {
            if (self::matchesPrefix($packed, (string) inet_pton($network), $bits)) {
                return false;
            }
        }

        return true;
    }

    private static function matchesPrefix(string $packed, string $network, int $bits): bool
    {
        if (strlen($packed) !== strlen($network)) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
