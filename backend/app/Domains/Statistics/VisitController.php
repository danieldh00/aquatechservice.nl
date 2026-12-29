<?php

namespace App\Domains\Statistics;

use App\Domains\Site\PageCache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The browser tells here that it shows a page (frontend/src/site/count-visit.ts). Pages come from caches, so the server
 * cannot count them itself, and most bots do not run the script. The answer is always the same and empty.
 */
final readonly class VisitController
{
    public const string PATH = '/bezoek';

    /** In a minute from one address. */
    private const int MAX_PER_VISITOR = 60;

    private const string BOTS = '/bot|crawl|spider|slurp|headless|lighthouse|preview|monitor|python|curl|wget/i';

    public function __construct(private PageCache $pages) {}

    public function __invoke(Request $request): Response
    {
        if ($this->counts($request)) {
            // An empty `from` starts a visit too; only without it this is a next page.
            $source = $request->has('from') ? Source::fromHost($request->string('from')->toString()) : null;
            PageView::add($this->path($request->string('path')->toString()), $source);
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    private function counts(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent !== '' && preg_match(self::BOTS, $agent) !== 1
            // Another site must not count for this one. Old browsers do not send the header.
            && $request->headers->get('Sec-Fetch-Site', 'same-origin') === 'same-origin'
            // Only the admin sets this cookie, so this is somebody of the company.
            && ! $request->cookies->has(config()->string('session.cookie'))
            && RateLimiter::attempt("visit:{$request->ip()}", self::MAX_PER_VISITOR, static fn (): bool => true);
    }

    /** As in the sitemap, or '' for any other address: those are endless. */
    private function path(string $sent): string
    {
        $wanted = mb_strtolower(trim(rawurldecode($sent), '/'));
        foreach ($this->pages->knownPaths() as $path) {
            if (mb_strtolower($path) === $wanted) {
                return "/{$path}";
            }
        }

        return '';
    }
}
