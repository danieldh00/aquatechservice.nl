<?php

namespace App\Domains\Site\Models;

use App\Domains\Builder\PageLayout;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The texts and images of one public page. $name says which: DatabasePages::FIXED or LOCATION.
 *
 * @property-read PageLayout|null $layout
 */
#[Unguarded]
class Page extends Model
{
    public const string HOME = 'home';

    /** Names of pages under /hvtberegening/ that are linked in the footer and on the sitemap start with this. */
    public const string LOCATION = 'hvtberegening_';

    /**
     * What was made of it in the page builder.
     *
     * @return HasOne<PageLayout, $this>
     */
    public function layout(): HasOne
    {
        return $this->hasOne(PageLayout::class);
    }
}
