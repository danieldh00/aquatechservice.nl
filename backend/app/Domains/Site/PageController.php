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

        $origin = $this->origin($request);
        // One address per page: the site also answers on www and after /index.php.
        $canonical = rtrim($origin.$request->getPathInfo(), '/');

        return Inertia::render($page->component, [
            ...$page->props,
            'seo' => [...$page->seo, 'canonical' => $canonical],
            'footer' => $page->footer,
        ])->withViewData([
            'photo' => $page->photo(),
            'structuredData' => StructuredData::json($page, $origin, $canonical),
        ]);
    }

    private function origin(Request $request): string
    {
        $isReal = in_array($request->getHost(), (array) config('site.hosts'), true);

        return $isReal ? SitemapController::ORIGIN : $request->getSchemeAndHttpHost();
    }
}
