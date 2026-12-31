<?php

namespace App\Domains\SearchConsole;

use App\Domains\Site\LocationAddress;
use Illuminate\Support\Str;

/**
 * Finds the location page that a search is about: "beregeningsinstallatie aanleggen zwolle" belongs to /beregening/zwolle, also when Google
 * shows another page for it. Pages about a subject, such as /beregening/druppelirrigatie, work the same way.
 */
final readonly class PlaceMatch
{
    /** The pages about wells have this in front of the place. */
    private const string WELL = 'waterbron-laten-maken-';

    private const string ABOUT_WELLS = '/bron|grondwater|boring|\bboren\b|\bput\b/';

    /** More words than any place or subject has. */
    private const int LONGEST = 5;

    /** @var array<string, array{well?: string, other?: string}> By the place without dashes: "de bilt" is /beregening/debilt */
    private array $places;

    /** @param  list<string>  $pages  Keys of SearchPages */
    public function __construct(array $pages)
    {
        $places = [];
        foreach ($pages as $page) {
            if (str_starts_with($page, '/'.LocationAddress::FOLDER.'/')) {
                $slug = Str::after($page, '/'.LocationAddress::FOLDER.'/');
                $places[str_replace('-', '', Str::after($slug, self::WELL))][str_starts_with($slug, self::WELL) ? 'well' : 'other'] ??= $page;
            }
        }
        $this->places = $places;
    }

    /** The key of the page, or null when no page has the place or subject of this search. */
    public function page(string $search): ?string
    {
        $words = array_values(array_filter(explode('-', LocationAddress::slug(mb_substr($search, 0, 200))), static fn (string $word): bool => $word !== ''));
        $isAboutWells = preg_match(self::ABOUT_WELLS, implode(' ', $words)) === 1;
        // The longest name first: it says the most.
        for ($length = min(self::LONGEST, count($words)); $length > 0; $length--) {
            for ($start = 0; $start + $length <= count($words); $start++) {
                $place = $this->places[implode('', array_slice($words, $start, $length))] ?? null;
                if ($place !== null) {
                    return $place[$isAboutWells ? 'well' : 'other'] ?? array_first($place);
                }
            }
        }

        return null;
    }
}
