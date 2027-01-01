<?php

namespace App\Domains\SearchConsole;

use App\Domains\Seo\ContentPage;
use App\Domains\Seo\ContentPages;
use App\Domains\Seo\SeoSuggester;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The searches of Google that belong to one page, for the form of that page. `elsewhere` means that Google showed other pages for it.
 *
 * @phpstan-type Found array{name: string, clicks: int, impressions: int, position: float, elsewhere: bool}
 */
final readonly class PageSearches
{
    /** On the form, and for AI: more is no help for one page. */
    private const int SHOWN = 25;

    private const int FOR_AI = 10;

    /** Shorter words, such as "in" and "de", say nothing about the subject. */
    private const int SHORTEST_WORD = 4;

    public function __construct(private SearchConsoleApi $google, private SearchFigures $figures, private SearchPages $pages, private ContentPages $content, private SeoSuggester $suggester) {}

    /** Cheap: this holds up the form. */
    public function isFor(Model $item): bool
    {
        return preg_match('/^(pages|services|projects):/', ContentPages::key($item)) === 1 && $this->google->site() !== '';
    }

    /**
     * Null when Google tells of no search for this page.
     *
     * @return array{rows: list<array{name: string, clicks: int, impressions: int, position: float, elsewhere: bool, missing: list<string>}>, total: int, path: string, ready: bool, fields: list<array{name: string, label: string}>, error?: string}|null
     */
    public function card(Model $item): ?array
    {
        $key = ContentPages::key($item);
        $page = $this->content->find($key);
        if ($page === null) {
            return null;
        }
        $card = ['path' => SuggestionController::PATH."/{$key}", 'ready' => $this->suggester->isReady(), 'fields' => $page->textFields];
        try {
            $rows = $this->rows($key);
        } catch (SearchConsoleFailed $failed) {
            return ['rows' => [], 'total' => 0, ...$card, 'error' => $failed->getMessage()];
        }
        if ($rows === []) {
            return null;
        }
        $text = $this->plain($page);

        return [
            'rows' => array_map(fn (array $row): array => [...$row, 'missing' => $this->missing($row['name'], $text)], array_slice($rows, 0, self::SHOWN)),
            'total' => count($rows),
            ...$card,
        ];
    }

    /**
     * The searches for a proposal, with the one that the user came for first. Only what Google gave, never a text of the browser.
     *
     * @return list<string>
     *
     * @throws SearchConsoleFailed
     */
    public function forAi(string $key, string $first): array
    {
        $names = array_column($this->rows($key), 'name');
        usort($names, static fn (string $a, string $b): int => ($b === $first) <=> ($a === $first));

        return array_slice($names, 0, self::FOR_AI);
    }

    /**
     * Every search that belongs to the page, see SearchTargets. A general page also has what else Google showed it for, unless that is about
     * the place of another page.
     *
     * @return list<Found>
     *
     * @throws SearchConsoleFailed
     */
    private function rows(string $key): array
    {
        $pages = $this->pages->all();
        $address = array_find_key($pages, static fn (array $page): bool => $page['item'] === $key);
        if ($address === null) {
            return [];
        }
        ['queries' => $queries, 'searches' => $searches] = $this->figures->report();
        $targets = new SearchTargets($pages, $searches);
        $isGeneral = $targets->isGeneral($address);
        $own = array_filter($searches[$address] ?? [], static function (array $row) use ($targets, $address, $isGeneral): bool {
            $target = $targets->page($row['name']);

            return $target === $address || ($isGeneral && ($target === null || $targets->isGeneral($target)));
        });
        $shown = array_column($own, 'name');
        $more = array_filter($queries, static fn (array $row): bool => $targets->page($row['name']) === $address && ! in_array($row['name'], $shown, true));

        return SearchFigures::sorted([
            ...array_map(static fn (array $row): array => [...$row, 'elsewhere' => false], array_values($own)),
            ...array_map(static fn (array $row): array => [...$row, 'elsewhere' => true], array_values($more)),
        ]);
    }

    /**
     * The words of a search that are nowhere on the page. A part of a longer word counts as there.
     *
     * @return list<string>
     */
    private function missing(string $search, string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $search, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST_WORD
            && ! str_contains($text, Str::lower(Str::ascii($word))))));
    }

    private function plain(ContentPage $page): string
    {
        $texts = array_map(static fn (array $text): string => html_entity_decode(strip_tags(str_replace('<', ' <', $text['html'])), ENT_QUOTES | ENT_HTML5), $page->texts);

        return Str::lower(Str::ascii(implode(' ', [$page->title, $page->description, $page->heading, ...$texts])));
    }
}
