<?php
declare(strict_types=1);

namespace App\Core;

/** IPv4/IPv6 address and CIDR helpers for the IP whitelist. */
final class IpRange
{
    public static function isValid(string $range): bool
    {
        [$ip, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if ($bits === null) {
            return true;
        }
        $max = str_contains($ip, ':') ? 128 : 32;
        return ctype_digit($bits) && (int) $bits <= $max;
    }

    public static function contains(string $range, string $ip): bool
    {
        [$subnet, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        if ($bits === null) {
            return $ipBin === $subnetBin;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;
        if (substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }
        if ($remainder === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $remainder)) & 0xFF);
        return (($ipBin[$bytes] & $mask) === ($subnetBin[$bytes] & $mask));
    }

    public static function inAny(array $ranges, string $ip): bool
    {
        foreach ($ranges as $range) {
            if (self::contains($range, $ip)) {
                return true;
            }
        }
        return false;
    }
}
