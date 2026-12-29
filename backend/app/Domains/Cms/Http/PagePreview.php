<?php

namespace App\Domains\Cms\Http;

use App\Domains\Site\SitePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A page as visitors would get it, at an address of the admin: only for who is signed in, and CmsPage keeps it out of every cache. */
final class PagePreview
{
    public static function render(SitePage $page, Request $request): Response
    {
        // The document of the public site; the middleware of the admin already chose its own.
        Inertia::setRootView('app');

        return Inertia::render($page->component, [
            ...$page->props,
            'seo' => [...$page->seo, 'canonical' => $request->url()],
            'footer' => $page->footer,
        ]);
    }
}
