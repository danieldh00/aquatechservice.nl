<?php

namespace App\Domains\Site;

/**
 * Texts of the admin can still link to /hvtberegening/. The page gets the new address in place of it, so that visitors and
 * search engines do not have to follow a redirect. The stored text stays as it is.
 */
final readonly class OldLinks
{
    /** A link to an old address, from the start of the value of `href` up to the "?", the "#" or the end. */
    private const string LINK = '(?:https?://(?:www\.)?(?:aquatechservice|hvtberegening)\.nl/|/|(?:\.\./)+)?'.LocationAddress::OLD_FOLDER.'/';

    public function __construct(private DatabasePages $site) {}

    public function replace(SitePage $page): SitePage
    {
        $props = $page->props;
        array_walk_recursive($props, function (mixed &$value): void {
            if ($value instanceof RichHtml) {
                $value = $value->with($this->inHtml($value->html));
            } elseif (is_string($value)) {
                $value = $this->inHtml($this->link($value));
            }
        });

        /** @var array<string, mixed> $props */
        return new SitePage($page->component, $props, $page->seo, $page->footer, $page->kind, $page->facts);
    }

    /** A text that is a link and nothing else, as the page builder has for its buttons. */
    private function link(string $value): string
    {
        if (preg_match('~^'.self::LINK.'([^?#<>"]+)([^<>"]*)$~iD', $value, $found) !== 1) {
            return $value;
        }
        $new = $this->site->movedTo(LocationAddress::OLD_FOLDER.'/'.trim(rawurldecode($found[1]), '/'));

        return $new === null ? $value : $new.$found[2];
    }

    private function inHtml(string $html): string
    {
        if (stripos($html, LocationAddress::OLD_FOLDER.'/') === false) {
            return $html;
        }

        return preg_replace_callback('~(\shref\s*=\s*)(["\'])('.self::LINK.'(?:(?!\2)[^<>])+)\2~i', function (array $found): string {
            $link = html_entity_decode($found[3], ENT_QUOTES | ENT_HTML5);
            $new = $this->link($link);

            return $new === $link ? $found[0] : $found[1].$found[2].e($new).$found[2];
        }, $html) ?? $html;
    }
}
