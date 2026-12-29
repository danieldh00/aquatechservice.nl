<?php

namespace App\Domains\Site;

/** Where the content of the public pages comes from. */
interface PageContent
{
    /**
     * @param  string  $path  Decoded path without slashes at the ends; '' is the homepage.
     */
    public function find(string $path): ?SitePage;

    /**
     * The paths for sitemap.xml, not encoded; '' is the homepage.
     *
     * @return list<string>
     */
    public function sitemapPaths(): array;
}
