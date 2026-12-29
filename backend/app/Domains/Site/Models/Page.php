<?php

namespace App\Domains\Site\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/** The texts and images of one public page. $name says which: DatabasePages::FIXED or LOCATION. */
#[Unguarded]
class Page extends Model
{
    public const string HOME = 'home';

    /** Names of pages under /hvtberegening/ that are linked in the footer and on the sitemap start with this. */
    public const string LOCATION = 'hvtberegening_';
}
