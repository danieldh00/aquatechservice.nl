<?php

namespace App\Domains\Statistics;

use BackedEnum;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * How often something happened on one day. As with PageView only totals, so that it needs no permission itself.
 *
 * @property string $day
 * @property string $event
 * @property int $times
 */
#[Unguarded]
abstract class DayTotal extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected static function addOne(BackedEnum $event): void
    {
        $row = ['day' => Date::now(PageView::ZONE)->toDateString(), 'event' => $event->value];
        static::query()->insertOrIgnore([...$row, 'times' => 0]);
        static::query()->where($row)->increment('times');
    }
}
