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
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! self::inRange($ip, '100.64.0.0', 10)         // carrier-grade NAT
            && ! str_starts_with(strtolower($ip), 'fd')     // unique local IPv6
            && ! str_starts_with(strtolower($ip), 'fe80');  // link-local IPv6
    }

    private static function inRange(string $ip, string $network, int $bits): bool
    {
        $ipLong = ip2long($ip);
        if ($ipLong === false) {
            return false;
        }
        $mask = -1 << (32 - $bits);

        return ($ipLong & $mask) === ((int) ip2long($network) & $mask);
    }
}
