<?php

namespace App\Domains\Statistics;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * How often a page was shown on one day. Only totals: no address, browser or number of the visitor is kept, so nobody
 * can be followed.
 *
 * @property string $day
 * @property string $path
 * @property string $source
 * @property int $views
 * @property int $visits only in the sums of Kpis
 */
#[Unguarded]
class PageView extends Model
{
    /** The days are those of the office. */
    public const string ZONE = 'Europe/Amsterdam';

    public $timestamps = false;

    public $incrementing = false;

    /** @param  Source|null  $source  Null for a next page of the same visit. */
    public static function add(string $path, ?Source $source): void
    {
        self::query()->upsert(
            ['day' => Date::now(self::ZONE)->toDateString(), 'path' => $path, 'source' => $source->value ?? '', 'views' => 1],
            ['day', 'path', 'source'],
            ['views' => DB::raw('page_views.views + 1')],
        );
    }
}
