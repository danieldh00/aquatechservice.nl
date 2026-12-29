<?php

namespace App\Domains\Site;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PageController
{
    public function __invoke(Request $request, PageContent $content): Response|RedirectResponse
    {
        $page = $content->find(trim($request->decodedPath(), '/'));
        if ($page === null) {
            // The old site sent unknown locations to the homepage.
            return $request->is('hvtberegening/*') ? redirect('/') : abort(404);
        }

        return Inertia::render($page->component, [
            ...$page->props,
            'seo' => [...$page->seo, 'canonical' => $request->url()],
            'footer' => $page->footer,
        ]);
    }
}
