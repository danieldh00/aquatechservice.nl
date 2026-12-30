<?php

namespace App\Domains\Cms;

use Dom\HTMLDocument;

/** The photos inside a text: which file one shows, what its alt text is, and making a file of one that is in the text itself. */
final class TextPhotos
{
    /** Kinds of images that the site takes; SVG is not one of them, it can hold scripts. */
    private const array KINDS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    /** Inside quotes, with a backslash in front of those in JSON. */
    private const string INSIDE = '~(?<=["\'])data:image/(?:jpe?g|png|webp|gif);base64,([A-Za-z0-9+/=\s]++)(?=\\\\?["\'])~i';

    /** @var array<string, string> Path by the content: the same photo in two texts is one file. */
    private array $stored = [];

    /**
     * Makes a file of every photo that is in the text itself. Only the address changes; a photo that cannot be read stays as it is.
     *
     * @param  string  $text  HTML, or JSON with HTML in it
     * @param  string  $name  What the files are called
     */
    public function toFiles(string $text, string $name): string
    {
        return preg_replace_callback(self::INSIDE, function (array $found) use ($name): string {
            $path = $this->store($found[1], $name);

            return $path === null ? $found[0] : (string) Images::url($path);
        }, $text) ?? $text;
    }

    private function store(string $code, string $name): ?string
    {
        $photo = PhotoMetadata::remove((string) base64_decode($code));
        $size = $photo === null ? false : @getimagesizefromstring($photo);
        $extension = $size === false ? null : self::KINDS[$size[2]] ?? null;

        return $photo === null || $extension === null ? null : $this->stored[hash('xxh128', $photo)] ??= Images::put($photo, $name, $extension);
    }

    /**
     * The photos in a text that are files of this site.
     *
     * @return list<array{path: string, alt: string}> Path inside /storage/
     */
    public static function in(string $html): array
    {
        $photos = [];
        foreach (self::read($html)?->querySelectorAll('img') ?? [] as $image) {
            $path = self::path($image->getAttribute('src') ?? '');
            if ($path !== null) {
                $photos[] = ['path' => $path, 'alt' => trim($image->getAttribute('alt') ?? '')];
            }
        }

        return $photos;
    }

    /** The text with this alt text at every place where it shows the photo; exactly the same text when it does not. */
    public static function describe(string $html, string $path, string $alt): string
    {
        return self::change($html, $path, 'alt', $alt);
    }

    /** The value of an image field or a text with another photo in place of this one; exactly the same when it does not show it. */
    public static function replace(string $value, string $from, string $to): string
    {
        return $value === $from ? $to : self::change($value, $from, 'src', (string) Images::url($to));
    }

    private static function change(string $html, string $path, string $attribute, string $value): string
    {
        $document = self::read($html);
        $changed = false;
        foreach ($document?->querySelectorAll('img') ?? [] as $image) {
            if (self::path($image->getAttribute('src') ?? '') === $path && $image->getAttribute($attribute) !== $value) {
                $image->setAttribute($attribute, $value);
                $changed = true;
            }
        }

        return $changed ? $document->body->innerHTML ?? $html : $html;
    }

    /** Path inside /storage/ of an address in a text; null when it is not an image of this site. */
    public static function path(string $address): ?string
    {
        $hosts = implode('|', array_map(static fn (mixed $host): string => preg_quote(is_string($host) ? $host : '', '~'), (array) config('site.hosts')));

        return preg_match("~^(?:https?://(?:{$hosts})/|/|(?:\\.\\./)*)storage/(images/[^/?#]+)(?:[?#]|$)~i", trim($address), $found) === 1
            ? rawurldecode($found[1]) : null;
    }

    /** Most texts have no photo, and reading HTML takes time. */
    private static function read(string $html): ?HTMLDocument
    {
        return stripos($html, '<img') === false ? null : HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR, 'UTF-8');
    }
}
