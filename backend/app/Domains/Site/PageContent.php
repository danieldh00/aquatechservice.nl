<?php

namespace App\Domains\Site;

/**
 * Where the content of the public pages comes from.
 *
 * For now that is the captured copy of the old site (CapturedPages). Once the data model of the CMS is known, a
 * database implementation takes its place in AppServiceProvider; routes, controller and Vue pages stay as they are.
 */
interface PageContent
{
    /**
     * @param  string  $path  Decoded path without slashes at the ends; '' is the homepage.
     */
    public function find(string $path): ?SitePage;

    public function sitemapXml(): string;
}
