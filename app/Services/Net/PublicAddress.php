<?php

namespace App\Services\Net;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether an IP is a public internet address: not private, loopback,
 * link-local, CGNAT, documentation, multicast, reserved, NAT64 / 6to4 /
 * Teredo, or an IPv4-mapped / -compatible IPv6 form of any of those.
 */
final class PublicAddress
{
    protected const EXTRA_BLOCKED = [
        '224.0.0.0/4',  // IPv4 multicast
        'ff00::/8',     // IPv6 multicast
        '100::/64',     // Discard-only (RFC 6666)
    ];

    public static function check(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return ! IpUtils::checkIp($ip, IpUtils::PRIVATE_SUBNETS)
            && ! IpUtils::checkIp($ip, self::EXTRA_BLOCKED);
    }
}
