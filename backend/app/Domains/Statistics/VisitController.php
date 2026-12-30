<?php

namespace App\Domains\Statistics;

use App\Domains\Site\PageCache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The browser tells here that it shows a page (frontend/src/site/count-visit.ts). Pages come from caches, so the server
 * cannot count them itself, and most bots do not run the script. The answer is always the same and empty.
 */
final readonly class VisitController
{
    public const string PATH = '/bezoek';

    /** In a minute from one visitor. */
    private const int MAX_PER_VISITOR = 60;

    public function __construct(private PageCache $pages, private Visitors $visitors) {}

    public function __invoke(Request $request): Response
    {
        if ($this->visitors->counts($request, 'visit', self::MAX_PER_VISITOR)) {
            // An empty `from` starts a visit too; only without it this is a next page.
            PageView::add($this->pages->knownPath($request->string('path')->toString()), Source::fromRequest($request));
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
