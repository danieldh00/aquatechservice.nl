<?php

namespace App\Domains\Statistics;

use App\Domains\Settings\Settings;
use Symfony\Component\HttpFoundation\IpUtils;

/** The internet addresses of the company itself, set in the CMS. Visits from there do not count. */
final readonly class OwnAddresses
{
    /** A wider range is a mistake that would leave out real visitors. */
    private const int WIDEST_V4 = 16;

    private const int WIDEST_V6 = 32;

    /** One connection gets a whole /64, in which devices change their address all the time. */
    private const int NETWORK_V6 = 64;

    public function __construct(private Settings $settings) {}

    public function contains(?string $address): bool
    {
        return $address !== null && IpUtils::checkIp($address, array_map(self::range(...), Settings::addresses($this->settings->get(Settings::OWN_ADDRESSES))));
    }

    /** What is wrong with one line of the setting; null when it is good. */
    public static function problem(string $line): ?string
    {
        $parts = explode('/', $line, 2);
        $address = $parts[0];
        $bits = $parts[1] ?? null;
        if (filter_var($address, FILTER_VALIDATE_IP) === false || ($bits !== null && preg_match('/^\d{1,3}$/', $bits) !== 1)) {
            return "{$line} is geen geldig IP-adres of bereik.";
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false) {
            return "{$line} is een intern adres. Vul het adres in waarmee je op internet zit.";
        }
        [$widest, $most] = self::isV6($address) ? [self::WIDEST_V6, 128] : [self::WIDEST_V4, 32];

        return $bits === null || ((int) $bits >= $widest && (int) $bits <= $most)
            ? null
            : "Het bereik {$line} kan niet: na de / hoort een getal van {$widest} tot en met {$most}.";
    }

    private static function range(string $line): string
    {
        return self::isV6($line) && ! str_contains($line, '/') ? $line.'/'.self::NETWORK_V6 : $line;
    }

    private static function isV6(string $address): bool
    {
        return str_contains($address, ':');
    }
}
