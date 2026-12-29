<?php

namespace App\Domains\Clarity;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * What Clarity saw on one day, of the whole site or of one page.
 *
 * @property string $day
 * @property string $path
 * @property int $sessions
 * @property float $scroll
 * @property int $seconds
 * @property int $dead_clicks
 * @property int $rage_clicks
 * @property int $quick_backs
 * @property int $errors
 */
#[Unguarded]
class ClarityDay extends Model
{
    /** The path of the row for the whole site: a visit of three pages is in the rows of all three. */
    public const string SITE = '*';

    public $timestamps = false;

    public $incrementing = false;
}
