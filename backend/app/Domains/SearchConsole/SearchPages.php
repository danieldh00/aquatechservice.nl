<?php

namespace App\Domains\SearchConsole;

use App\Domains\Seo\ContentPages;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\PageContent;

/** Brings the addresses that Google knows and the pages of the CMS together. */
final readonly class SearchPages
{
    public function __construct(private ContentPages $content, private PageContent $site) {}

    /**
     * The pages in the sitemap that show their own content, by key(). `path` is as in the sitemap, `item` the key in ContentPages.
     *
     * @return array<string, array{item: string, label: string, path: string, editPath: string}>
     */
    public function all(): array
    {
        $paths = [];
        foreach ($this->site->sitemapPaths() as $path) {
            $paths[self::key($path)] ??= $path;
        }
        $pages = [];
        foreach ($this->content->all() as $page) {
            $key = $page->path === null || $page->shows !== null ? null : self::key($page->path);
            if ($key !== null && isset($paths[$key])) {
                $pages[$key] = ['item' => $page->key, 'label' => $page->label, 'path' => $paths[$key], 'editPath' => $page->editPath];
            }
        }

        return $pages;
    }

    /** The same for every way to write the address of one page: capitals, encoding, a slash at the end and the old folder do not matter. */
    public static function key(string $path): string
    {
        return '/'.trim(mb_strtolower(LocationAddress::current(mb_scrub(rawurldecode($path)))), '/');
    }
}
