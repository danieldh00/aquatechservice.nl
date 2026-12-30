<?php

namespace App\Domains\Statistics;

/** How often visitors clicked on the phone number and on WhatsApp on one day. */
final class ContactClick extends DayTotal
{
    public static function add(ContactWay $way): void
    {
        self::addOne($way);
    }
}
