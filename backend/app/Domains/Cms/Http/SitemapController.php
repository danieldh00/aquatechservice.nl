<?php

namespace App\Domains\Cms\Http;

use App\Domains\Site\PageContent;
use Illuminate\Http\RedirectResponse;

/**
 * The button "Generate Sitemap" of the old CMS. There it wrote a file; here sitemap.xml always comes straight from the
 * content, so the button only tells what is in it.
 */
final class SitemapController
{
    public function __invoke(PageContent $content): RedirectResponse
    {
        $number = count($content->sitemapPaths());

        return back()->with('status', "De sitemap is bijgewerkt en heeft {$number} adressen. Dit gebeurt voortaan ook vanzelf bij elke wijziging.");
    }
}
