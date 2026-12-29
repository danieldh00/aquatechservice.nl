<?php

namespace App\Domains\Site\Models;

use App\Domains\Site\DatabasePages;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/** The texts and images of one public page. $name says which: DatabasePages::FIXED or LOCATION. */
#[Unguarded]
class Page extends Model
{
    public const string HOME = 'home';

    /** Names of pages under /hvtberegening/ that are linked in the footer and on the sitemap start with this. */
    public const string LOCATION = 'hvtberegening_';

    /** Whether the site finds this page by its name, so that the name must not change. */
    public function isFixed(): bool
    {
        return in_array($this->name, DatabasePages::FIXED, true);
    }
}
