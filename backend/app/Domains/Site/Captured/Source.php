<?php

namespace App\Domains\Site\Captured;

use RuntimeException;

/**
 * Reads values out of the HTML of one captured page. The old Blade templates print fixed markup around every value, so
 * patterns on the source give back the value as it was stored, which a DOM parser would already have rewritten.
 */
final readonly class Source
{
    public function __construct(private string $html) {}

    /** The first group of the pattern, or null when the page does not have it. */
    public function raw(string $pattern): ?string
    {
        return preg_match($pattern, $this->html, $match) === 1 ? $match[1] : null;
    }

    /** Like raw(), for a value the template always has. */
    public function required(string $pattern): string
    {
        return $this->raw($pattern) ?? throw new RuntimeException("Captured page lacks {$pattern}");
    }

    /** A plain text value: entities decoded, spaces around it removed. */
    public function text(string $pattern): string
    {
        return self::decode($this->required($pattern));
    }

    public function optionalText(string $pattern): ?string
    {
        $value = $this->raw($pattern);

        return $value === null ? null : self::decode($value);
    }

    /** The part of the page inside the pattern, to read further values from. */
    public function part(string $pattern): self
    {
        return new self($this->required($pattern));
    }

    /**
     * Every match as an own part.
     *
     * @return list<self>
     */
    public function parts(string $pattern): array
    {
        preg_match_all($pattern, $this->html, $matches);

        return array_map(static fn (string $html): self => new self($html), $matches[1] ?? []);
    }

    /** The path of an own address, so that pages also work on another domain. */
    public function path(string $pattern): string
    {
        $url = $this->text($pattern);
        $path = str_starts_with($url, CapturedPages::ORIGIN) ? substr($url, strlen(CapturedPages::ORIGIN)) : $url;

        return $path === '' ? '/' : $path;
    }

    private static function decode(string $value): string
    {
        return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
