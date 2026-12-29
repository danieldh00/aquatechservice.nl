<?php

namespace App\Domains\Seo;

use App\Domains\Cms\Images;

/**
 * Knows which files the site has and how big they are. The files of the old site are only in the container of the web
 * server, so their sizes are in site-files.json; SeoTest checks that list against the files.
 */
final class SiteFiles
{
    /** @var array<string, int>|null */
    private ?array $old = null;

    /** @return array<string, int> Size in bytes by path, without a slash in front. */
    public function old(): array
    {
        if ($this->old === null) {
            /** @var array<string, int> $sizes */
            $sizes = json_decode((string) file_get_contents(__DIR__.'/site-files.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->old = $sizes;
        }

        return $this->old;
    }

    /** @return int|null In bytes; null when there is no such file. */
    public function size(string $path): ?int
    {
        if (isset($this->old()[$path])) {
            return $this->old()[$path];
        }
        // Only uploads: the path can come from a link that somebody typed.
        if (preg_match('~^storage/(images/[\w.-]+)$~', $path, $match) !== 1) {
            return null;
        }
        $file = Images::path($match[1]);
        $size = $file === null ? false : filesize($file);

        return $size === false ? null : $size;
    }
}
