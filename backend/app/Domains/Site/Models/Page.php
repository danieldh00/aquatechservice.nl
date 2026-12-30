<?php

namespace App\Domains\Site\Models;

use App\Domains\Builder\PageLayout;
use App\Domains\Site\LocationAddress;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The texts and images of one public page. $name says which: DatabasePages::FIXED or LOCATION.
 *
 * A draft is in no query, so whatever makes the site cannot show one by accident. Only the admin asks for withDrafts().
 * Only a draft can go to the archive (LocationCopies::discard()); the database refuses it for a page that is online.
 *
 * @property bool $is_draft Visitors do not see it yet
 * @property bool|null $on_sitemap Chosen for a page whose name does not start with LOCATION; null: not chosen yet
 * @property-read PageLayout|null $layout
 */
#[Unguarded]
class Page extends Model
{
    use SoftDeletes;

    public const string HOME = 'home';

    /** Names of location pages that are always linked on the sitemap start with this. The admin shows it as LocationAddress::SHOWN. */
    public const string LOCATION = 'hvtberegening_';

    /** The scope that leaves out the drafts. */
    public const string ONLINE = 'online';

    protected $attributes = ['is_draft' => false];

    protected static function booted(): void
    {
        self::addGlobalScope(self::ONLINE, static function (Builder $query): void {
            $query->where('pages.is_draft', false);
        });
    }

    protected function casts(): array
    {
        return ['is_draft' => 'boolean', 'on_sitemap' => 'boolean'];
    }

    /** @return Attribute<string, string|null> */
    protected function name(): Attribute
    {
        return Attribute::set(static fn (?string $name): ?string => $name === null ? null : LocationAddress::stored($name));
    }

    /** The name as the admin shows it. */
    public function shownName(): string
    {
        return LocationAddress::shown($this->name);
    }

    /** @return Builder<self> */
    public static function withDrafts(): Builder
    {
        return self::query()->withoutGlobalScope(self::ONLINE);
    }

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
