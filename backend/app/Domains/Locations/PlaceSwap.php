<?php

namespace App\Domains\Locations;

use App\Domains\Site\Models\Page;
use Generator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Puts another place name in the texts of a location page. Only what a visitor reads changes: a link or the name of a file
 * with the place in it stays, because the new page has no pages or images of its own.
 *
 * With $marks everything it did is marked in the text, see segments(): that is the preview, made by the same code.
 */
final class PlaceSwap
{
    /** Where the company is. In a text about where it comes from this name stays, whatever page is copied. */
    private const string OWN_PLACE = 'nunspeet';

    /** What stands before the name of the own place in such a text: "Aqua Tech Service uit", "Vanuit", "8072 GP". */
    private const string OWN_BEFORE = '/(?:(?<!\pL)(?:van)?uit|(?<!\pL)gevestigd (?:in|te)|vestiging(?: in| te)?|\d{4} ?[A-Z]{2},?)\s*$/ui';

    /** What makes another word of a name: Nunspeetse, Nunspeets, Nunspeeter. */
    private const array ENDINGS = ['s', 'se', 'er', 'ers', 'naar', 'naren'];

    /** Characters that are in no text, around a replaced name and around one that stays. */
    private const array NEW = ["\u{E000}", "\u{E001}"];

    private const array KEPT = ["\u{E002}", "\u{E003}"];

    private readonly string $pattern;

    private readonly bool $isOwnPlace;

    public function __construct(private readonly string $old, private readonly string $new, private readonly bool $marks = false)
    {
        $this->pattern = '~(?<![\p{L}\p{N}])('.self::inText($old).')([\p{L}\p{N}]*+)~ui';
        $this->isOwnPlace = self::key($old) === self::OWN_PLACE;
    }

    /** The same for every way to write a name in an address: 't harde, 'tharde and T-Harde. */
    public static function key(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name)));
    }

    /** A name as the last part of an address, by the rule of the CMS (frontend/src/cms/slug.ts) and without accents. */
    public static function slug(string $place): string
    {
        $slug = (string) preg_replace(["/[^a-z0-9'\s-]+/", '/\s+/'], ['', '-'], Str::lower(Str::ascii(trim($place))));

        return trim($slug, '-');
    }

    /** Text without HTML. In the keywords a name is often written without a capital; in a sentence that is another word: huizen. */
    public function text(string $text, bool $areKeywords = false): string
    {
        return $this->swap($this->clean($text), '', $areKeywords);
    }

    public function html(string $html): string
    {
        $done = $before = '';
        foreach (self::parts($this->clean($html)) as [$text, $tag]) {
            $done .= $this->swap($text, $before, false);
            $before = mb_substr($before.$text, -80);
            if (preg_match('~^</?(?:br|p|div|li|td|h\d)\b~i', $tag) === 1) {
                $before .= ' ';
            }
            // Only with the quote that ends it: the rest is not for a visitor.
            $done .= self::replace('~(\s(?:alt|title)=")([^"]*+)(?=")~i', fn (array $found): string => $found[1].$this->swap($found[2], '', false), $tag);
        }

        return $done;
    }

    /** The name of the new page, which makes its address; null when the place is not in the name of the example. */
    public function name(string $name): ?string
    {
        if (! str_starts_with($name, Page::LOCATION)) {
            return null;
        }
        $letters = implode("[\s'._-]*", str_split(self::key($this->old)));
        $slug = self::replace("~(?<![a-z0-9])'?{$letters}(?![a-z0-9])~i", fn (): string => $this->mark(self::slug($this->new), self::NEW),
            Str::ascii(substr($name, strlen(Page::LOCATION))), $count);

        return $count === 0 ? null : Page::LOCATION.$slug;
    }

    /** The name as the page itself writes it, for somebody who typed it without its capitals. */
    public static function asWritten(string $place, string $title): string
    {
        return preg_match('~(?<![\p{L}\p{N}])'.self::inText($place).'(?![\p{L}\p{N}])~ui', $title, $found) === 1 ? self::plain($found[0]) : $place;
    }

    /**
     * A marked text in pieces, without its HTML: `new` was replaced, `kept` still has the name of the example.
     *
     * @return list<array{text: string, kind: 'new'|'kept'|''}>
     */
    public static function segments(string $marked): array
    {
        $text = '';
        foreach (self::parts($marked) as [$between, $tag]) {
            $text .= $between.match (true) {
                // A description of an image or a link is only readable outside its tag.
                preg_match('~\s(?:alt|title)="([^"]*?[\x{E000}-\x{E003}][^"]*+)~ui', $tag, $found) === 1 => " [{$found[1]}] ",
                preg_match('~^<(?:br|/p|/div|/h\d|/li)\b~i', $tag) === 1 => "\n",
                default => '',
            };
        }
        $text = (string) preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u'], [' ', "\n"], html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
        $segments = [];
        foreach (preg_split('/([\x{E000}\x{E002}][^\x{E001}\x{E003}]*+[\x{E001}\x{E003}])/u', trim($text), flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            $segments[] = [
                'text' => str_replace([...self::NEW, ...self::KEPT], '', $piece),
                'kind' => match (true) {
                    str_starts_with($piece, self::NEW[0]) => 'new',
                    str_starts_with($piece, self::KEPT[0]) => 'kept',
                    default => '',
                },
            ];
        }

        return $segments;
    }

    /**
     * An HTML text in pieces: a readable part, and the tag or comment after it. It reads the text once from start to end, so
     * that no text takes long or much memory, however strange it is.
     *
     * @return Generator<int, array{string, string}>
     */
    private static function parts(string $html): Generator
    {
        $from = 0;
        while (preg_match('~<(?:!--|/?[a-z])~i', $html, $found, PREG_OFFSET_CAPTURE, $from) === 1) {
            $start = $found[0][1];
            if ($found[0][0] === '<!--') {
                $close = strpos($html, '-->', $start);
                $end = $close === false ? strlen($html) : $close + 3;
            } else {
                // Without an end a browser shows nothing of the rest either.
                $isTag = preg_match('~\G<(?:"[^"]*+"|\'[^\']*+\'|[^\'">]++)*+>~', $html, $tag, 0, $start) === 1;
                $end = $isTag ? $start + strlen($tag[0]) : strlen($html);
            }
            yield [substr($html, $from, $start - $from), substr($html, $start, $end - $start)];
            $from = $end;
        }
        yield [substr($html, $from), ''];
    }

    /** @param  string  $before  The readable text in front of it */
    private function swap(string $text, string $before, bool $areKeywords): string
    {
        if (preg_match_all($this->pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            throw new RuntimeException(preg_last_error_msg());
        }
        $done = '';
        $end = 0;
        foreach ($matches as [[$all, $start], [$name], [$ending]]) {
            $near = $before.substr($text, max(0, $start - 200), min($start, 200));
            $done .= substr($text, $end, $start - $end).$this->swapOne($all, self::plain($name), $ending, $near, $areKeywords);
            $end = $start + strlen($all);
        }

        return $done.substr($text, $end);
    }

    /**
     * @param  string  $all  As it stands in the text, $ending included
     * @param  string  $ending  The rest of the word
     * @param  string  $before  What stands in front of it
     */
    private function swapOne(string $all, string $written, string $ending, string $before, bool $areKeywords): string
    {
        if ($ending !== '') {
            return $written === $this->old && in_array($ending, self::ENDINGS, true) ? $this->mark($all, self::KEPT) : $all;
        }
        $new = match (true) {
            $written === $this->old => $this->new,
            $written === Str::upper($this->old) => Str::upper($this->new),
            $areKeywords && $written === Str::lower($this->old) => Str::lower($this->new),
            default => null,
        };

        return $new === null || ($this->isOwnPlace && $this->isAboutTheCompany($before))
            ? $this->mark($all, self::KEPT)
            : $this->mark($new, self::NEW);
    }

    private function isAboutTheCompany(string $before): bool
    {
        return preg_match(self::OWN_BEFORE, self::plain(mb_scrub($before))) === 1;
    }

    /** @param  array{string, string}  $signs */
    private function mark(string $text, array $signs): string
    {
        return $this->marks ? $signs[0].$text.$signs[1] : $text;
    }

    private function clean(string $text): string
    {
        return $this->marks ? str_replace([...self::NEW, ...self::KEPT], '', $text) : $text;
    }

    /** One way to write a text: without HTML entities, with a straight apostrophe and ordinary spaces. */
    private static function plain(string $text): string
    {
        $text = str_replace(["\u{2019}", "\u{2018}", '`'], "'", html_entity_decode($text, ENT_QUOTES | ENT_HTML5));

        return (string) preg_replace('/[\s\x{A0}]+/u', ' ', $text);
    }

    /** The expression that finds a name in a text, also when an editor wrote a character of it as an entity. */
    private static function inText(string $place): string
    {
        $parts = array_map(static function (string $character): string {
            $entity = htmlentities($character, ENT_QUOTES | ENT_HTML5);

            return match (true) {
                $character === "'" => "(?:['\u{2019}\u{2018}`]|&#0?39;|&apos;|&[rl]squo;)",
                $character === ' ' => '(?:[\s\x{A0}]|&nbsp;|&\#160;)+',
                $entity !== $character => '(?:'.preg_quote($character, '~').'|'.preg_quote($entity, '~').')',
                default => preg_quote($character, '~'),
            };
        }, mb_str_split($place));

        return implode('', $parts);
    }

    /** @param  callable(array<string>): string  $new */
    private static function replace(string $pattern, callable $new, string $text, ?int &$count = null): string
    {
        return preg_replace_callback($pattern, $new, $text, count: $count) ?? throw new RuntimeException(preg_last_error_msg());
    }
}
