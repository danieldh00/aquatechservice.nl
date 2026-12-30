<?php

namespace App\Domains\Statistics;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * How often the cookie notice was shown, accepted and refused on one day. As with PageView only totals, so that it needs no
 * permission itself.
 *
 * @property string $day
 * @property string $event
 * @property int $times
 */
#[Unguarded]
class CookieAnswer extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    public static function add(CookieEvent $event): void
    {
        self::query()->upsert(
            ['day' => Date::now(PageView::ZONE)->toDateString(), 'event' => $event->value, 'times' => 1],
            ['day', 'event'],
            ['times' => DB::raw('cookie_answers.times + 1')],
        );
    }
}
