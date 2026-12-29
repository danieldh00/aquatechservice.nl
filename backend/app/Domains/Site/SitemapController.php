<?php

namespace App\Domains\Site;

use Illuminate\Http\Response;

final class SitemapController
{
    /** The addresses in the sitemap are always those of the real site, also on a test address. */
    private const string ORIGIN = 'https://aquatechservice.nl';

    public function __invoke(PageContent $content): Response
    {
        $urls = array_map(
            static fn (string $path): string => '    <url><loc>'.e(self::ORIGIN.$path)."</loc></url>\n",
            $content->sitemapPaths(),
        );
        // Not a Blade view: PHP can read the first line of the XML as its own opening tag.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".implode('', $urls)."</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'text/xml; charset=UTF-8']);
    }
}
