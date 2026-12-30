<?php

namespace App\Domains\Locations;

use App\Domains\Builder\Blocks;
use App\Domains\Builder\PageLayout;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use App\Domains\Site\PageCache;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes many location pages from one example: the same page with another place name (Justin, TAK-0575). They start as drafts.
 * A page that is already there, online or as a draft, is never changed.
 *
 * @phpstan-type State 'new'|'online'|'draft'|'double'|'wrong'|'long'
 * @phpstan-type Checked array{place: string, state: State, address: string}
 * @phpstan-type Copy array{name: string, fields: array<string, string>, blocks: list<array<string, mixed>>|null}
 */
final class LocationCopies
{
    public const int MAX_PLACES = 100;

    /** Of all copies together, in bytes: an example can have images inside its texts. */
    private const int MAX_SIZE = 50_000_000;

    /** Length of the columns with one line. */
    private const int LINE = 255;

    public const string PLACE = "/^(?=.*\pL)[\pL'][\pL\pM' .()-]{0,59}$/uD";

    /** Fields with one line, and with HTML. The keywords are apart, see PlaceSwap::text(). */
    private const array LINES = ['title', 'title2', 'title3', 'meta_title'];

    private const array HTML = ['text1', 'text2', 'text3', 'text4', 'text5', 'text6'];

    /** For the lock of the database: one at a time makes or publishes location pages. */
    private const int LOCK = 575;

    /** @return Builder<Page> The pages that can be an example. */
    public static function examples(): Builder
    {
        return Page::withDrafts()->whereRaw('starts_with(name, ?)', [Page::LOCATION])->orderBy('id');
    }

    /** The place that a page is about, by what its title and its address have in common; '' when that is not clear. */
    public static function guess(Page $page): string
    {
        $address = self::key($page->name);
        foreach ([$page->title, $page->title2, $page->meta_title] as $title) {
            $words = preg_split('/\s+/u', trim($title ?? '')) ?: [];
            $found = '';
            foreach (array_keys($words) as $from) {
                for ($length = 1; $length <= 4 && $from + $length <= count($words); $length++) {
                    $place = trim(implode(' ', array_slice($words, $from, $length)), " ,.:;?!|-\u{A0}");
                    $key = PlaceSwap::key($place);
                    if (strlen($key) > strlen(PlaceSwap::key($found)) && str_ends_with($address, $key) && preg_match(self::PLACE, $place) === 1
                        && (new PlaceSwap($place, 'x'))->name($page->name) !== null) {
                        $found = $place;
                    }
                }
            }
            if ($found !== '') {
                return $found;
            }
        }

        return '';
    }

    /**
     * What would happen with every name. Nothing is made.
     *
     * @param  list<string>  $places
     * @return list<Checked>
     */
    public static function check(Page $example, string $old, array $places): array
    {
        $rows = [];
        self::each($example, $old, $places, static function (array $row) use (&$rows): void {
            $rows[] = $row;
        });

        return $rows;
    }

    /**
     * Makes a draft for every new place.
     *
     * @param  list<string>  $places
     * @return list<int> The new pages
     */
    public static function make(Page $example, string $old, array $places, int $userId): array
    {
        return self::alone(static function () use ($example, $old, $places, $userId): array {
            $made = [];
            self::each($example, $old, $places, static function (array $row, ?array $copy) use ($example, $userId, &$made): void {
                if ($copy === null) {
                    return;
                }
                $page = $example->replicate()->forceFill([...$copy['fields'], 'name' => $copy['name'], 'is_draft' => true]);
                // Nothing changes for visitors, so the page cache can stay.
                $page->saveQuietly();
                if ($copy['blocks'] !== null) {
                    PageLayout::query()->create([
                        'page_id' => $page->id, 'published' => $copy['blocks'], 'live' => true, 'published_at' => now(),
                        'version' => (int) now()->getTimestampMs(), 'updated_by' => $userId,
                    ]);
                }
                $made[] = $page->id;
            });

            return $made;
        });
    }

    /**
     * Every text of the copy in which the name was, or still is, in the example.
     *
     * @return list<array{label: string, segments: list<array{text: string, kind: 'new'|'kept'|''}>}>
     */
    public static function preview(Page $example, string $old, string $new): array
    {
        $copy = self::copy($example, new PlaceSwap($old, $new, marks: true));
        $texts = [['Webadres', $copy === null ? '' : LocationAddress::of($copy['name'])]];
        $labels = [
            'title' => 'Titel', 'title2' => 'Titel 2', 'title3' => 'Titel 3', 'meta_title' => 'Meta titel',
            'meta_description' => 'Meta omschrijving', 'meta_keywords' => 'Meta keywords',
        ];
        foreach ($copy['fields'] ?? [] as $field => $text) {
            $texts[] = [$labels[$field] ?? 'Tekst '.substr($field, -1), $text];
        }
        foreach ($copy['blocks'] ?? [] as $number => $block) {
            array_walk_recursive($block, static function (mixed $text) use (&$texts, $number): void {
                if (is_string($text)) {
                    $texts[] = ['Paginabouwer, blok '.($number + 1), $text];
                }
            });
        }
        $shown = [];
        foreach ($texts as [$label, $text]) {
            $segments = PlaceSwap::segments($text);
            if (array_any($segments, static fn (array $segment): bool => $segment['kind'] !== '')) {
                $shown[] = ['label' => $label, 'segments' => $segments];
            }
        }

        return $shown;
    }

    /**
     * Puts drafts online. One whose address got a page in the meantime stays a draft.
     *
     * @param  array<mixed>  $ids
     * @return array{online: int, refused: list<string>}
     */
    public static function publish(array $ids): array
    {
        return self::alone(static function () use ($ids): array {
            $taken = self::taken();
            $online = 0;
            $refused = [];
            foreach (Page::withDrafts()->where('is_draft', true)->whereKey($ids)->orderBy('id')->get(['id', 'name', 'title']) as $page) {
                $key = self::key($page->name);
                if (($taken[$key] ?? '') === 'online') {
                    $refused[] = $page->title ?? $page->shownName();

                    continue;
                }
                $taken[$key] = 'online';
                Page::withDrafts()->whereKey($page->id)->update(['is_draft' => false]);
                $online++;
            }
            if ($online > 0) {
                PageCache::clear();
            }

            return ['online' => $online, 'refused' => $refused];
        });
    }

    /**
     * Puts drafts in the archive. A page that is online stays, whatever is asked.
     *
     * @param  array<mixed>  $ids
     * @return int How many
     */
    public static function discard(array $ids): int
    {
        // Nothing changes for visitors, so the page cache can stay.
        return self::alone(static fn (): int => Page::withDrafts()->where('is_draft', true)->whereKey($ids)->toBase()
            ->update(['deleted_at' => now()]));
    }

    /** Whether there is a page or a draft with this address. Inside a transaction no other one can come until its end. */
    public static function isTaken(string $name): bool
    {
        return self::alone(static fn (): bool => isset(self::taken()[self::key($name)]));
    }

    /** The same for names that make one address, also when that has its dashes elsewhere. */
    private static function key(string $name): string
    {
        return PlaceSwap::key(LocationAddress::slug($name));
    }

    /**
     * @param  list<string>  $places
     * @param  Closure(Checked, Copy|null): void  $do  With the copy for a new page
     */
    private static function each(Page $example, string $old, array $places, Closure $do): void
    {
        $taken = self::taken();
        $listed = [];
        foreach ($places as $given) {
            $place = self::place($given);
            $copy = null;
            $address = '';
            if (preg_match(self::PLACE, $place) !== 1 || PlaceSwap::key($place) === '') {
                $state = 'wrong';
            } else {
                $swap = new PlaceSwap($old, $place);
                $name = $swap->name($example->name) ?? $example->name;
                $key = self::key($name);
                $address = LocationAddress::of($name);
                $state = isset($listed[$key]) ? 'double' : ($taken[$key] ?? 'new');
                $listed[$key] = true;
                if ($state === 'new') {
                    $copy = self::copy($example, $swap);
                    $state = $copy === null ? 'long' : 'new';
                }
            }
            $do(['place' => Str::limit(mb_scrub($place), 80), 'state' => $state, 'address' => $address], $copy);
        }
    }

    /** One way to write a name: the apostrophe of a phone is another one, and a list can have a dash or a comma around it. */
    public static function place(string $given): string
    {
        $straight = str_replace(["\u{2019}", "\u{2018}", '`', "\u{00B4}"], "'", mb_scrub($given));

        return trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', $straight), " \t,;-");
    }

    /** Whether so many copies of this page are too much for one time. */
    public static function isTooMuch(Page $example, int $number): bool
    {
        $size = strlen((string) json_encode([$example->getAttributes(), PageLayout::liveBlocks($example)?->published], JSON_PARTIAL_OUTPUT_ON_ERROR));

        return $size * $number > self::MAX_SIZE;
    }

    /** @return Copy|null Null when a text gets too long with this name. */
    private static function copy(Page $example, PlaceSwap $swap): ?array
    {
        $fields = [];
        foreach ([...self::LINES, 'meta_description', 'meta_keywords', ...self::HTML] as $field) {
            $text = $example->getAttribute($field);
            if (! is_string($text)) {
                continue;
            }
            $fields[$field] = in_array($field, self::HTML, true) ? $swap->html($text) : $swap->text($text, $field === 'meta_keywords');
        }
        $name = $swap->name($example->name) ?? $example->name;
        $lines = [$name, ...array_intersect_key($fields, array_flip(self::LINES))];
        if (array_any($lines, static fn (string $line): bool => mb_strlen($line) > self::LINE)) {
            return null;
        }
        $blocks = [];
        // As visitors see the example: what is only a draft in the page builder stays there.
        $published = PageLayout::liveBlocks($example)?->published;
        foreach ($published ?? [] as $block) {
            $type = is_string($block['type'] ?? null) ? $block['type'] : '';
            $new = self::swapBlock(Blocks::KINDS[$type] ?? [], $block, $swap);
            if ($new === null) {
                return null;
            }
            $blocks[] = $new;
        }

        return ['name' => $name, 'fields' => $fields, 'blocks' => $published === null ? null : $blocks];
    }

    /**
     * @param  array<string, int|string|array{max: int, fields: array<string, int|string>}>  $rules
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null
     */
    private static function swapBlock(array $rules, array $values, PlaceSwap $swap): ?array
    {
        foreach ($rules as $name => $rule) {
            $value = $values[$name] ?? null;
            if (is_array($rule) && is_array($value)) {
                $items = [];
                foreach ($value as $item) {
                    /** @var array<string, mixed> $item */
                    $items[] = self::swapBlock($rule['fields'], $item, $swap) ?? [];
                }
                if (in_array([], $items, true)) {
                    return null;
                }
                $values[$name] = $items;
            } elseif (is_string($value) && $rule === 'html') {
                $values[$name] = $swap->html($value);
            } elseif (is_string($value) && is_int($rule)) {
                $values[$name] = $swap->text($value);
                if (mb_strlen($values[$name]) > $rule) {
                    return null;
                }
            }
        }

        return $values;
    }

    /** @return array<string, 'online'|'draft'> Every page there is, by key(). */
    private static function taken(): array
    {
        $taken = [];
        // Online last, so that it wins from a draft with the same address.
        foreach (Page::withDrafts()->orderByDesc('is_draft')->get(['id', 'name', 'is_draft']) as $page) {
            $taken[self::key($page->name)] = $page->is_draft ? 'draft' : 'online';
        }

        return $taken;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private static function alone(Closure $do): mixed
    {
        return DB::transaction(static function () use ($do): mixed {
            DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);

            return $do();
        });
    }
}
