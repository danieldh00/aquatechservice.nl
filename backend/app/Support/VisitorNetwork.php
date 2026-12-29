<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Who counts as one visitor for a limit: an IPv4 address, or the /64 that one IPv6 connection gets as a whole. */
final class VisitorNetwork
{
    public static function of(Request $request): string
    {
        $address = (string) $request->ip();
        $bytes = str_contains($address, ':') ? inet_pton($address) : false;
        // The first half is empty for an IPv4 address that is written as IPv6, and those differ in the second half.
        if ($bytes === false || strlen($bytes) !== 16 || trim(substr($bytes, 0, 8), "\0") === '') {
            return $address;
        }

        return inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
