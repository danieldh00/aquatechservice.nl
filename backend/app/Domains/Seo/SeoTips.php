<?php

namespace App\Domains\Seo;

use App\Domains\Cms\TextPhotos;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\PageCache;
use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Measures the stored content of the whole site and says what can be better, see Check. It never changes anything.
 * The outcome is kept until the content changes.
 *
 * @phpstan-type Tip array{check: string, place: string, detail: string}
 * @phpstan-type Report list<array{key: string, label: string, path: string|null, editPath: string, ownAddress: string|null, tips: list<Tip>}>
 */
final readonly class SeoTips
{
    private const array VAGUE = [
        'hier', 'klik hier', 'klik', 'lees meer', 'lees verder', 'lees hier meer', 'meer', 'meer info', 'meer informatie',
        'deze pagina', 'pagina', 'link', 'deze link', 'website', 'bekijk', 'bekijk hier', 'artikel',
    ];

    public function __construct(private ContentPages $content, private Links $links, private SiteFiles $files) {}

    /** @return Report */
    public function all(): array
    {
        // The version first: content that changes meanwhile gets another key.
        return PageCache::store()->remember('seo.'.PageCache::version(), 86400, fn (): array => $this->measure());
    }

    /**
     * The tips for one item or its key, the most important first; null for content without a page of its own.
     *
     * @return list<array{check: string, level: string, title: string, advice: string, source: string|null, place: string, detail: string}>|null
     */
    public function for(Model|string $item): ?array
    {
        $key = is_string($item) ? $item : ContentPages::key($item);
        foreach ($this->all() as $page) {
            if ($page['key'] === $key) {
                return array_map(static fn (array $tip): array => [
                    ...self::describe(Check::from($tip['check'])),
                    'place' => $tip['place'],
                    'detail' => $tip['detail'],
                ], $page['tips']);
            }
        }

        return null;
    }

    /** @return array{check: string, level: string, title: string, advice: string, source: string|null} */
    public static function describe(Check $check): array
    {
        return [
            'check' => $check->value,
            'level' => $check->level()->value,
            'title' => $check->title(),
            'advice' => $check->advice(),
            'source' => $check->source(),
        ];
    }

    /** @return Report */
    private function measure(): array
    {
        $pages = $this->content->all();
        // What nobody sees must not count as a double of something else.
        $shown = array_filter($pages, static fn (ContentPage $page): bool => $page->shows === null && $page->path !== null);

        $titles = $descriptions = $fixedTitles = $fixedDescriptions = $sentences = $linked = [];
        foreach ($shown as $page) {
            $titles[Str::lower($page->title ?? DatabasePages::DEFAULT_TITLE)][] = $page->label;
            $descriptions[Str::lower($page->description ?? '')][] = $page->label;
            $fixedTitles[$this->withoutOwnWords($page->title ?? '', $page)][] = $page->label;
            $fixedDescriptions[$this->withoutOwnWords($page->description ?? '', $page)][] = $page->label;
            foreach (array_unique($this->sentences($page)) as $sentence) {
                $sentences[$sentence] = ($sentences[$sentence] ?? 0) + 1;
            }
        }

        $report = $inTexts = [];
        $paths = array_values(array_filter(array_column($shown, 'path')));
        foreach ($pages as $page) {
            $inTexts[$page->key] = $page->shows === null ? $this->checkTexts($page, $linked, $paths) : [];
        }
        foreach ($pages as $page) {
            $tips = match (true) {
                $page->shows !== null => [$this->tip(Check::OtherPage, '', "{$page->path} toont de pagina \"{$page->shows}\".")],
                $page->path === null => [
                    ...(isset($linked[$page->key]) || $page->onSitemap === false ? [] : [$this->tip(Check::NoLinks, '', $page->ownAddress === null
                        ? 'Bezoekers zien deze pagina nergens: het adres toont een andere pagina.'
                        : "Staat op {$page->ownAddress}, maar geen enkele link gaat erheen.")]),
                    ...$inTexts[$page->key],
                    ...$this->checkImages($page),
                ],
                default => [
                    ...$this->checkTitle($page, $titles, $fixedTitles),
                    ...$this->checkDescription($page, $descriptions, $fixedDescriptions),
                    ...$this->checkSameText($page, $sentences),
                    ...$inTexts[$page->key],
                    ...$this->checkImages($page),
                ],
            };
            $order = array_flip(array_column(Check::cases(), 'value'));
            usort($tips, static fn (array $a, array $b): int => $order[$a['check']] <=> $order[$b['check']]);
            $report[] = ['key' => $page->key, 'label' => $page->label, 'path' => $page->path, 'editPath' => $page->editPath, 'ownAddress' => $page->ownAddress, 'tips' => $tips];
        }

        return $report;
    }

    /**
     * @param  array<string, list<string>>  $titles
     * @param  array<string, list<string>>  $fixed
     * @return list<Tip>
     */
    private function checkTitle(ContentPage $page, array $titles, array $fixed): array
    {
        $tips = [];
        if (trim($page->heading) === '') {
            $tips[] = $this->tip(Check::MissingHeading, 'Titel', 'Het veld is leeg.');
        }
        $title = trim($page->title ?? '');
        if ($title === '') {
            return [...$tips, $this->tip(Check::MissingTitle, $page->titlePlace, 'Het veld is leeg; de pagina heet nu "'.DatabasePages::DEFAULT_TITLE.'".')];
        }

        $same = $this->others($titles[Str::lower($page->title ?? '')] ?? [], $page);
        $words = $this->withoutOwnWords($title, $page);
        $alike = count($fixed[$words] ?? []);
        if ($same !== []) {
            $tips[] = $this->tip(Check::DuplicateTitle, $page->titlePlace, "\"{$title}\" staat ook op {$this->names($same)}.");
        } elseif ($alike >= Rules::FIXED_TEXT_PAGES && str_word_count($words) >= Rules::WORDS_IN_SENTENCE) {
            $tips[] = $this->tip(Check::FixedTitle, $page->titlePlace, "\"{$title}\": {$alike} pagina's hebben deze titel met alleen een andere naam erin.");
        }
        if (mb_strlen($title) > Rules::LONG_TITLE) {
            $tips[] = $this->tip(Check::LongTitle, $page->titlePlace, mb_strlen($title).' tekens.');
        }

        return $tips;
    }

    /**
     * @param  array<string, list<string>>  $descriptions
     * @param  array<string, list<string>>  $fixed
     * @return list<Tip>
     */
    private function checkDescription(ContentPage $page, array $descriptions, array $fixed): array
    {
        $place = 'Meta omschrijving';
        $text = trim($page->description ?? '');
        if ($text === '') {
            return [$this->tip(Check::MissingDescription, $place, 'Het veld is leeg.')];
        }

        $tips = [];
        $same = $this->others($descriptions[Str::lower($page->description ?? '')] ?? [], $page);
        $words = $this->withoutOwnWords($text, $page);
        $alike = count($fixed[$words] ?? []);
        if ($same !== []) {
            $tips[] = $this->tip(Check::DuplicateDescription, $place, "Precies hetzelfde als bij {$this->names($same)}.");
        } elseif ($alike >= Rules::FIXED_TEXT_PAGES && str_word_count($words) >= Rules::WORDS_IN_SENTENCE) {
            $tips[] = $this->tip(Check::DuplicateDescription, $place, "Op {$alike} pagina's hetzelfde met alleen een andere naam erin.");
        }
        $length = mb_strlen($text);
        if ($length > Rules::LONG_DESCRIPTION) {
            $tips[] = $this->tip(Check::LongDescription, $place, "{$length} tekens.");
        } elseif ($length < Rules::SHORT_DESCRIPTION) {
            $tips[] = $this->tip(Check::ShortDescription, $place, "{$length} tekens: \"{$text}\".");
        }

        return $tips;
    }

    /**
     * @param  array<string, int>  $sentences  Number of pages with the sentence
     * @return list<Tip>
     */
    private function checkSameText(ContentPage $page, array $sentences): array
    {
        $all = $shared = 0;
        foreach ($this->sentences($page) as $sentence) {
            $words = count(explode(' ', $sentence));
            $all += $words;
            $shared += ($sentences[$sentence] ?? 0) > 1 ? $words : 0;
        }
        $percent = $all === 0 ? 0 : (int) round(100 * $shared / $all);

        return $percent < Rules::SAME_TEXT_PERCENT ? [] : [
            $this->tip(Check::SameText, 'Teksten', "{$percent}% van de tekst staat ook op andere pagina's, de woorden uit de titel niet meegeteld."),
        ];
    }

    /**
     * @param  array<string, true>  $linked  Gets the key of every page that a text links to
     * @param  list<string>  $paths  Addresses of the pages
     * @return list<Tip>
     */
    private function checkTexts(ContentPage $page, array &$linked, array $paths): array
    {
        $tips = [];
        $hasText = false;
        foreach ($page->texts as ['place' => $place, 'html' => $html]) {
            if (trim($html) === '') {
                continue;
            }
            $hasText = true;
            // Most texts have neither, and reading HTML takes the most time here.
            if (stripos($html, '<a') === false && stripos($html, '<img') === false) {
                continue;
            }
            $document = HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR, 'UTF-8');
            foreach ($document->querySelectorAll('a[href]') as $link) {
                $text = Str::squish($link->textContent ?? '');
                $href = $link->getAttribute('href') ?? '';
                $name = $text === '' ? 'Link zonder tekst' : "Link \"{$text}\"";
                $target = $this->links->target($href, $page->path ?? '/');
                if ($target !== null && $target['key'] !== null && $target['key'] !== $page->key) {
                    $linked[$target['key']] = true;
                }
                if ($target !== null && $target['state'] !== 'ok') {
                    $tips[] = $target['state'] === 'broken'
                        ? $this->tip(Check::BrokenLink, $place, "{$name} gaat naar {$target['to']}, en dat bestaat niet.{$this->meant($target['to'], $paths)}")
                        : $this->tip(Check::RedirectedLink, $place, "{$name} komt na een omweg uit op {$target['to']}.");
                }
                $isImage = $link->querySelector('img') !== null;
                if (($text === '' && ! $isImage) || in_array(trim(Str::lower($text), ' .!:›»>'), self::VAGUE, true)) {
                    $tips[] = $this->tip(Check::VagueLink, $place, "{$name} naar {$href}.");
                }
            }
            foreach ($document->querySelectorAll('img') as $number => $image) {
                $name = 'Foto '.($number + 1).' in de tekst';
                $source = $image->getAttribute('src') ?? '';
                if (trim($image->getAttribute('alt') ?? '') === '') {
                    $tips[] = $this->tip(Check::MissingAlt, $place, "{$name} heeft geen alt-tekst.");
                }
                if (str_starts_with($source, 'data:')) {
                    $size = intdiv(strlen($source), 1000);
                    if ($size >= Rules::INLINE_IMAGE_KB) {
                        $tips[] = $this->tip(Check::InlineImage, $place, "{$name} maakt de pagina {$size} kB groter.");
                    }
                } elseif (($this->links->target($source, $page->path ?? '/')['state'] ?? 'ok') === 'broken') {
                    $tips[] = $this->tip(Check::MissingImage, $place, "{$name} ({$source}) is er niet.");
                } elseif (($path = TextPhotos::path($source)) !== null && intdiv($this->files->size("storage/{$path}") ?? 0, 1000) >= Rules::LARGE_IMAGE_KB) {
                    $tips[] = $this->tip(Check::LargeImage, $place, "{$name} is ".intdiv($this->files->size("storage/{$path}") ?? 0, 1000).' kB.');
                }
            }
        }
        // The sitemap has only links, by design.
        if (! $hasText && $page->texts !== []) {
            $tips[] = $this->tip(Check::EmptyPage, 'Teksten', 'Alle tekstvelden zijn leeg.');
        }

        return $tips;
    }

    /**
     * Names the page that a wrong address was meant for, when only one is that close: "&amp;" for "&", or one wrong character.
     *
     * @param  list<string>  $paths
     */
    private function meant(string $address, array $paths): string
    {
        $address = html_entity_decode($address, ENT_QUOTES | ENT_HTML5);
        $close = in_array($address, $paths, true) ? [$address] : array_values(array_filter(
            $paths,
            static fn (string $path): bool => $path !== '/' && levenshtein($address, $path) === 1,
        ));

        return count($close) === 1 ? " Bedoeld is waarschijnlijk {$close[0]}." : '';
    }

    /** @return list<Tip> */
    private function checkImages(ContentPage $page): array
    {
        $tips = [];
        foreach ($page->images as ['place' => $place, 'path' => $path]) {
            $size = $this->files->size("storage/{$path}");
            if ($size === null) {
                $tips[] = $this->tip(Check::MissingImage, $place, basename($path).' is er niet.');
            } elseif (intdiv($size, 1000) >= Rules::LARGE_IMAGE_KB) {
                $tips[] = $this->tip(Check::LargeImage, $place, basename($path).' is '.intdiv($size, 1000).' kB.');
            }
        }

        return $tips;
    }

    /** @return Tip */
    private function tip(Check $check, string $place, string $detail): array
    {
        return ['check' => $check->value, 'place' => $place, 'detail' => $detail];
    }

    /**
     * The sentences of a page without the words of its title, so that "beregening in Soest" and "beregening in Zeist"
     * count as the same.
     *
     * @return list<string>
     */
    private function sentences(ContentPage $page): array
    {
        $sentences = [];
        foreach ($page->texts as ['html' => $html]) {
            $html = preg_replace(['~src="data:[^"]*"~i', '~</?(p|h[1-6]|li|ul|ol|br|div|table|tr|td)\b[^>]*>~i'], ['', "\n"], $html) ?? '';
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
            foreach (preg_split('~(?<=[.!?:])\s+|\n+~u', $text) ?: [] as $sentence) {
                $words = $this->withoutOwnWords($sentence, $page);
                if (substr_count($words, ' ') + 1 >= Rules::WORDS_IN_SENTENCE) {
                    $sentences[] = $words;
                }
            }
        }

        return $sentences;
    }

    private function withoutOwnWords(string $text, ContentPage $page): string
    {
        return implode(' ', array_diff($this->words($text), $this->words($page->heading)));
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        preg_match_all("~[\p{L}\p{N}']+~u", Str::lower($text), $matches);

        return $matches[0];
    }

    /**
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function others(array $labels, ContentPage $page): array
    {
        return array_values(array_diff($labels, [$page->label]));
    }

    /** @param  list<string>  $labels */
    private function names(array $labels): string
    {
        $more = count($labels) - 2;

        return implode(' en ', array_slice($labels, 0, 2)).match (true) {
            $more > 1 => " en nog {$more} pagina's",
            $more === 1 => ' en nog 1 pagina',
            default => '',
        };
    }
}
