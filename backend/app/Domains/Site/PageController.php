<?php

namespace App\Domains\Site;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class PageController
{
    public function __invoke(Request $request, PageContent $content): Response|RedirectResponse
    {
        $path = trim($request->decodedPath(), '/');
        $page = $content->find($path);
        if ($page === null) {
            $new = $content->movedTo($path) ?? abort(404);

            return new RedirectResponse($new.(strstr($request->getRequestUri(), '?') ?: ''), 301);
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
