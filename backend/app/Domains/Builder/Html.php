<?php

namespace App\Domains\Builder;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Cleans the HTML of a text in the page builder. It is read as a browser reads it and then written again from scratch with
 * only what is on the lists below, so nothing of the input itself gets onto the page.
 */
final class Html
{
    /** Longest text, in bytes. The old site has texts with pictures inside them, up to 200 KB each. */
    public const int MAX = 1_000_000;

    /** Elements in one text; more is no text that somebody wrote. */
    private const int MAX_TAGS = 5000;

    /** Deeper elements lose their tag, their text stays. */
    private const int MAX_DEPTH = 24;

    private const array ALLOWED = [
        'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'br', 'a', 'img', 'blockquote', 'span', 'hr',
    ];

    private const array EMPTY = ['br', 'img', 'hr'];

    /** A browser makes these while somebody types. */
    private const array ALIASES = ['div' => 'p', 'strike' => 's', 'del' => 's'];

    /** Elements that go with everything in them. */
    private const array REMOVED = [
        'script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'textarea', 'select', 'title', 'head', 'xmp',
        'noembed', 'noframes', 'plaintext', 'audio', 'video', 'canvas',
    ];

    private const array STYLES = [
        'color', 'background', 'background-color', 'text-align', 'text-decoration', 'font-weight', 'font-style', 'font-family', 'font-size', 'line-height',
    ];

    /** @throws BuilderRefused */
    public static function clean(string $html): string
    {
        if (strlen($html) > self::MAX || substr_count($html, '<') > self::MAX_TAGS * 2) {
            throw BuilderRefused::tooLarge();
        }
        $body = HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR, 'UTF-8')->body;

        return $body === null ? '' : self::children($body, 0);
    }

    /** What stands in a text, without its layout. */
    public static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('~<(?:br|/p|/h\d|/li)\b[^>]*>~i', ' ', $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', $text));
    }

    /** Whether a text shows nothing at all. */
    public static function isEmpty(string $html): bool
    {
        return ! str_contains($html, '<img ') && self::text($html) === '';
    }

    /** An address that a link on the page may have; '' for any other. */
    public static function link(string $link): string
    {
        $link = trim($link);
        // A browser skips these inside an address, so java&#10;script: would work.
        if ($link === '' || strlen($link) > 1000 || preg_match('/[\x00-\x1F\x7F"<>\\\\`]/', $link) === 1) {
            return '';
        }
        if (preg_match('~^(?:https?://[^/]|mailto:|tel:)~i', $link) === 1) {
            return $link;
        }

        // On this site: no scheme before the first slash, and not //another.site.
        return preg_match('~^(?!//)[^:/?#]*(?:[/?#]|$)~', $link) === 1 ? $link : '';
    }

    private static function children(Node $parent, int $depth): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof Text) {
                $html .= htmlspecialchars((string) $node->data, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5);
            } elseif ($node instanceof Element) {
                $html .= self::element($node, $depth);
            }
        }

        return $html;
    }

    private static function element(Element $element, int $depth): string
    {
        $name = strtolower($element->localName);
        if (in_array($name, self::REMOVED, true)) {
            return '';
        }
        $tag = self::ALIASES[$name] ?? $name;
        // Without this limit a text with thousands of nested elements takes all memory.
        $inside = $depth > 200 ? '' : self::children($element, $depth + 1);
        if ($depth > self::MAX_DEPTH || ! in_array($tag, self::ALLOWED, true)) {
            return $inside;
        }
        $attributes = self::attributes($element, $tag);
        if ($attributes === null) {
            return $inside;
        }

        return in_array($tag, self::EMPTY, true) ? "<{$tag}{$attributes}>" : "<{$tag}{$attributes}>{$inside}</{$tag}>";
    }

    /** Null when the element makes no sense without an attribute that is not allowed. */
    private static function attributes(Element $element, string $tag): ?string
    {
        $attributes = [];
        if ($tag === 'a') {
            $link = self::link($element->getAttribute('href') ?? '');
            if ($link === '') {
                return null;
            }
            $attributes['href'] = $link;
            if (strtolower($element->getAttribute('target') ?? '') === '_blank') {
                $attributes += ['target' => '_blank', 'rel' => 'noopener'];
            }
        }
        if ($tag === 'img') {
            $source = self::image($element->getAttribute('src') ?? '');
            if ($source === '') {
                return null;
            }
            $attributes += ['src' => $source, 'alt' => mb_substr($element->getAttribute('alt') ?? '', 0, 300)];
            foreach (['width', 'height'] as $side) {
                $size = $element->getAttribute($side) ?? '';
                if (preg_match('/^\d{1,4}$/D', $size) === 1) {
                    $attributes[$side] = $size;
                }
            }
        }
        $title = $element->getAttribute('title') ?? '';
        if ($title !== '' && ($tag === 'a' || $tag === 'img')) {
            $attributes['title'] = mb_substr($title, 0, 300);
        }
        $style = self::style($element->getAttribute('style') ?? '');
        if ($style !== '') {
            $attributes['style'] = $style;
        }

        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= " {$name}=\"".htmlspecialchars($value, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5).'"';
        }

        return $html;
    }

    /** A picture of this site, or one inside the text itself. No SVG: it can hold scripts. */
    private static function image(string $source): string
    {
        $source = trim($source);
        if (preg_match('~^/storage/images/[\w(][\w .()%-]*$~D', $source) === 1) {
            return $source;
        }

        return preg_match('~^data:image/(?:png|jpeg|webp|gif);base64,[A-Za-z0-9+/=]++$~D', $source) === 1 ? $source : '';
    }

    private static function style(string $style): string
    {
        $kept = [];
        foreach (array_slice(explode(';', $style), 0, 30) as $rule) {
            [$name, $value] = [...explode(':', $rule, 2), ''];
            $name = strtolower(trim($name));
            $value = trim($value);
            // Colours, sizes and names of fonts; nothing that loads something or that a browser reads as anything else.
            if (in_array($name, self::STYLES, true) && preg_match('/^[\w#%.,\s\'"()+-]{1,200}$/D', $value) === 1
                && preg_match('/(?:url|image|expression|var|attr|element|src)\s*\(/i', $value) !== 1) {
                $kept[] = "{$name}: {$value}";
            }
        }

        return implode('; ', $kept);
    }
}
