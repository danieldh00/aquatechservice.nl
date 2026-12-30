<?php

namespace App\Domains\Statistics;

/** How often the cookie notice was shown, accepted and refused on one day. */
final class CookieAnswer extends DayTotal
{
    public static function add(CookieEvent $event): void
    {
        self::addOne($event);
    }
}
