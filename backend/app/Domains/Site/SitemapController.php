<?php

namespace App\Domains\Site;

use Illuminate\Http\Response;

final class SitemapController
{
    public function __invoke(PageContent $content): Response
    {
        return response($content->sitemapXml(), 200, ['Content-Type' => 'text/xml; charset=UTF-8']);
    }
}
