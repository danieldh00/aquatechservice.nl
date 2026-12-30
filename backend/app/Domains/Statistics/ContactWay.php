<?php

namespace App\Domains\Statistics;

/** How a visitor contacts the company without the form. A fixed list, because the browser of anyone can send anything. */
enum ContactWay: string
{
    case Phone = 'phone';
    case WhatsApp = 'whatsapp';
}
