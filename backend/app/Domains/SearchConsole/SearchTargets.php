<?php

namespace App\Domains\SearchConsole;

use App\Domains\Site\LocationAddress;
use Illuminate\Support\Str;

/**
 * Chooses the page to improve for a search. A search with a place belongs to the page of that place, whatever Google shows for it. Any
 * other search belongs to a general page or a service, and never to the page of a place (Daniël 2026-12-31), even when Google shows only those.
 *
 * @phpstan-import-type Row from SearchFigures
 */
final readonly class SearchTargets
{
    /** The pages about wells have this in front of the place. */
    private const string WELL = 'waterbron-laten-maken-';

    private const string ABOUT_WELLS = '/bron|grondwater|boring|\bboren\b|\bput\b/';

    /** A page under /beregening/ with one of these in its name is about a subject; the others are about a place. Bronckhorst is a place. */
    private const string SUBJECT = '/beregen|irrigat|pomp|sproei|druppel|bron(?!c)|tuin|sturing|landbouw|gazon|sport/';

    /** More words than any place or subject has. */
    private const int LONGEST = 5;

    /** Shorter words, and shorter parts of a word, say nothing about the subject. */
    private const int SHORTEST = 4;

    /** The part of every word that the name of a page has to have: "watertechniek" is in "water & pomptechniek". */
    private const float ALIKE = 0.6;

    /** @var array<string, array{well?: string, other?: string, project?: string}> By the place without dashes: "de bilt" is /beregening/debilt */
    private array $places;

    /** @var array<string, string> The same for the subjects */
    private array $subjects;

    /** @var array<string, string> The name of every page that is not about a place, services first */
    private array $general;

    /** @var array<string, string> By search, the general page that Google shows most for it */
    private array $shown;

    /**
     * @param  array<string, array{item: string, label: string, path: string, editPath: string}>  $pages  From SearchPages
     * @param  array<string, list<Row>>  $searches  From SearchFigures
     */
    public function __construct(array $pages, array $searches)
    {
        $places = $subjects = $general = [];
        foreach ($pages as $key => $page) {
            $slug = Str::after($key, '/'.LocationAddress::FOLDER.'/');
            if (preg_match('~^/project/.*-in-(.+)$~', $key, $project) === 1) {
                $places[str_replace('-', '', $project[1])]['project'] ??= $key;
            } elseif ($slug === $key) {
                $general[$key] = $page['label'];
            } elseif (str_starts_with($slug, self::WELL)) {
                $places[str_replace('-', '', Str::after($slug, self::WELL))]['well'] ??= $key;
            } elseif (preg_match(self::SUBJECT, $slug) !== 1) {
                $places[str_replace('-', '', $slug)]['other'] ??= $key;
            } else {
                $subjects[$key] = $slug;
            }
        }
        // One page about a well has its place in the middle.
        foreach ($subjects as $key => $slug) {
            if ($this->find(explode('-', $slug), $places) !== null) {
                unset($subjects[$key]);
            }
        }
        $this->places = $places;
        $this->subjects = array_flip(array_map(static fn (string $slug): string => str_replace('-', '', $slug), $subjects));
        $general += $subjects;
        uksort($general, static fn (string $a, string $b): int => str_starts_with($b, '/diensten/') <=> str_starts_with($a, '/diensten/'));
        $this->general = array_map(static fn (string $name): string => str_replace('-', ' ', LocationAddress::slug($name)), $general);

        $shown = $most = [];
        foreach (array_intersect_key($searches, $this->general) as $key => $rows) {
            foreach ($rows as $row) {
                // The s keeps a search for a number a text.
                if ($row['impressions'] > ($most["s{$row['name']}"] ?? -1)) {
                    [$most["s{$row['name']}"], $shown["s{$row['name']}"]] = [$row['impressions'], $key];
                }
            }
        }
        $this->shown = $shown;
    }

    /** The key of the page, or null when no page fits: a place without a page for example. */
    public function page(string $search): ?string
    {
        $words = array_values(array_filter(explode('-', LocationAddress::slug(mb_substr($search, 0, 200))), static fn (string $word): bool => $word !== ''));
        $place = $this->find($words, $this->places);
        if ($place !== null) {
            return $place[preg_match(self::ABOUT_WELLS, implode(' ', $words)) === 1 ? 'well' : 'other'] ?? $place['other'] ?? $place['well'] ?? $place['project'] ?? null;
        }

        return $this->find($words, $this->subjects) ?? $this->shown["s{$search}"] ?? $this->alike($words);
    }

    /** Whether a page can have searches that are not about its own place. */
    public function isGeneral(string $page): bool
    {
        return isset($this->general[$page]);
    }

    /**
     * What is known by some words next to each other, written as one. The longest name first: it says the most.
     *
     * @template T
     *
     * @param  list<string>  $words
     * @param  array<string, T>  $known
     * @return T|null
     */
    private function find(array $words, array $known): mixed
    {
        for ($length = min(self::LONGEST, count($words)); $length > 0; $length--) {
            for ($start = 0; $start + $length <= count($words); $start++) {
                $found = $known[implode('', array_slice($words, $start, $length))] ?? null;
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * The general page with a name that has most of every word.
     *
     * @param  list<string>  $words
     */
    private function alike(array $words): ?string
    {
        $words = array_filter($words, static fn (string $word): bool => strlen($word) >= self::SHORTEST);
        $best = null;
        $most = 0.0;
        if ($words === []) {
            return null;
        }
        foreach ($this->general as $key => $name) {
            $parts = array_map(fn (string $word): float => $this->part($word, $name), $words);
            if (min($parts) >= self::ALIKE && array_sum($parts) > $most) {
                [$best, $most] = [$key, array_sum($parts)];
            }
        }

        return $best;
    }

    /** How much of a word is in a name, from 0 to 1, in pieces that are long enough to mean something. */
    private function part(string $word, string $name): float
    {
        $found = $at = 0;
        while ($at <= strlen($word) - self::SHORTEST) {
            $length = 0;
            for ($try = self::SHORTEST; $at + $try <= strlen($word) && str_contains($name, substr($word, $at, $try)); $try++) {
                $length = $try;
            }
            $found += $length;
            $at += max(1, $length);
        }

        return $found / strlen($word);
    }
}
