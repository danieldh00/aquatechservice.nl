<?php

namespace App\Domains\Statistics;

/** What happened to the cookie notice. A fixed list, because the browser of anyone can send anything. */
enum CookieEvent: string
{
    case Shown = 'shown';
    case Agreed = 'agreed';
    case Refused = 'refused';
}
