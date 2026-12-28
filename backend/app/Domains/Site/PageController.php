<?php

namespace App\Domains\Site;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PageController
{
    public function __invoke(Request $request, PageContent $content): Response
    {
        $page = $content->find(trim($request->decodedPath(), '/')) ?? abort(404);

        return Inertia::render($page->component, [
            ...$page->props,
            'seo' => [...$page->seo, 'canonical' => $request->url()],
            'footer' => $page->footer,
        ]);
    }
}
