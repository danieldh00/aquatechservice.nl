<?php

namespace App\Domains\Site\Captured;

use App\Domains\Site\PageContent;
use App\Domains\Site\SitePage;
use RuntimeException;

/**
 * Temporary content source: the copy of the old site in this repository. Nothing is imported or stored, so nothing has
 * to be cleaned up when the database takes over.
 */
final readonly class CapturedPages implements PageContent
{
    public const string ORIGIN = 'https://aquatechservice.nl';

    public function __construct(private string $directory, private CapturedPageReader $reader) {}

    public function find(string $path): ?SitePage
    {
        if (array_intersect(explode('/', $path), ['.', '..']) !== []) {
            return null;
        }
        $file = rtrim("{$this->directory}/{$path}", '/').'/index.html';

        return is_file($file) ? $this->reader->read($path, new Source($this->contents($file))) : null;
    }

    public function sitemapXml(): string
    {
        return $this->contents("{$this->directory}/sitemap.xml");
    }

    private function contents(string $file): string
    {
        $contents = file_get_contents($file);

        return $contents === false ? throw new RuntimeException("Cannot read {$file}") : str_replace("\r\n", "\n", $contents);
    }
}
