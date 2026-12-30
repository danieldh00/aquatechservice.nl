<?php

namespace App\Domains\Site;

use App\Http\Middleware\HandleInertiaRequests;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the finished public pages, so that a visit takes no query and no rendering. Every change of the content clears
 * all of them. Only the addresses of the sitemap are kept, each of them once: the site also answers to endless variants
 * of the locations and to every other way to write an address, which would fill the disk.
 */
final readonly class PageCache
{
    private const int DAY = 86400;

    public function __construct(private PageContent $content, private HandleInertiaRequests $inertia) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->key($request);
        $kept = $key === null ? null : self::store()->get($key);
        if (is_array($kept) && is_string($kept['content'] ?? null) && is_array($kept['headers'] ?? null)) {
            return $this->finish($request, new Page($kept['content'], 200, $kept['headers']), 'hit');
        }

        /** @var Response $response */
        $response = $next($request);
        if ($key !== null && $this->isWrittenPlainly($request) && $this->isComplete($request, $response)) {
            // A page that cannot be kept, for example because the cache is being cleared right now, is still a good answer.
            rescue(static fn (): bool => self::store()->put($key, [
                'content' => $response->getContent(),
                'headers' => array_filter([
                    'Content-Type' => $response->headers->get('Content-Type'),
                    'Vary' => $response->headers->get('Vary'),
                    'X-Inertia' => $response->headers->get('X-Inertia'),
                ]),
            ], self::DAY), report: false);
        }

        return $this->finish($request, $response, $key === null ? 'bypass' : 'miss');
    }

    public static function clear(): void
    {
        // Not before the content is really saved, or a visitor in between puts the old page back.
        DB::afterCommit(static function (): void {
            // A page that is being made right now with the old content still gets the old version in its key.
            Cache::forever('pages.version', Str::random(12));
            // Only for the disk space: nobody gets a page of an earlier version. Fails when a visitor adds a page at the same moment.
            rescue(static fn (): bool => self::store()->clear(), report: false);
        });
    }

    /**
     * Changes with the content and with the release: put it in the key of everything that is made from the content. During an
     * update two releases use this cache at the same time.
     */
    public static function version(): string
    {
        $version = Cache::get('pages.version', '');

        return config()->string('app.release').'.'.(is_string($version) ? $version : '');
    }

    public static function store(): Repository
    {
        return Cache::store('pages');
    }

    /** Null for a request that must not come from the cache. */
    private function key(Request $request): ?string
    {
        $build = $this->inertia->version($request) ?? '';
        $isVisit = $request->headers->has('X-Inertia');
        if (! $request->isMethodCacheable()
            || $request->getQueryString() !== null
            || $request->headers->has('X-Inertia-Partial-Component')
            // A browser that still has the previous build must hear that from Inertia.
            || ($isVisit && $request->headers->get('X-Inertia-Version') !== $build)
        ) {
            return null;
        }

        $version = self::version();
        $path = trim($request->decodedPath(), '/');
        if (! in_array($path, $this->knownPaths(), true)) {
            return null;
        }

        return hash('xxh128', implode('|', [$version, $build, $isVisit ? 'visit' : 'document', $request->getScheme(), $request->getHost(), $path]));
    }

    /**
     * Whether this answer may be kept for everybody: a page repeats the address as it was asked, so only one that is written
     * as the links on the site do, and without another port. Not after a HEAD, that has no content.
     */
    private function isWrittenPlainly(Request $request): bool
    {
        $path = trim($request->decodedPath(), '/');
        // What a browser does with a link: only encode what cannot be in an address.
        $plain = preg_replace_callback('#[^A-Za-z0-9\-._~!$&\'()*+,;=:@/]#', static fn (array $found): string => rawurlencode($found[0]), $path);

        $hasStrangePort = $request->getHttpHost() !== $request->getHost() && $request->getSchemeAndHttpHost() !== config('app.url');

        return $request->isMethod('GET') && ! $hasStrangePort && $request->getRequestUri() === "/{$plain}";
    }

    /**
     * The paths that are kept, decoded and without slashes at the ends.
     *
     * @return list<string>
     */
    public function knownPaths(): array
    {
        $key = 'known.'.self::version();
        $kept = self::store()->get($key);
        if (is_array($kept)) {
            /** @var list<string> $kept */
            return $kept;
        }
        $known = $this->known();
        rescue(static fn (): bool => self::store()->put($key, $known, self::DAY), report: false);

        return $known;
    }

    /** The path as in the sitemap, with a slash in front, or '' for any other address: those are endless. */
    public function knownPath(string $sent): string
    {
        $wanted = mb_strtolower(trim(LocationAddress::current(rawurldecode($sent)), '/'));
        foreach ($this->knownPaths() as $path) {
            if (mb_strtolower($path) === $wanted) {
                return "/{$path}";
            }
        }

        return '';
    }

    /** @return list<string> */
    private function known(): array
    {
        return [
            ...array_map(static fn (string $path): string => trim(rawurldecode($path), '/'), $this->content->sitemapPaths()),
            DatabasePages::THANKS,
            'sitemap.xml',
        ];
    }

    /** Without the server that renders the pages Laravel sends an empty one: fine for a browser, not to keep. */
    private function isComplete(Request $request, Response $response): bool
    {
        return $response->getStatusCode() === 200
            && ($request->headers->has('X-Inertia')
                || $request->is('sitemap.xml')
                || str_contains((string) $response->getContent(), 'data-server-rendered="true"'));
    }

    /** The browser keeps the page too, but asks every time whether it changed. */
    private function finish(Request $request, Response $response, string $result): Response
    {
        $response->headers->set('X-Page-Cache', $result);
        if ($response->getStatusCode() === 200) {
            $response->headers->set('Cache-Control', 'public, no-cache');
            $response->setEtag(hash('xxh128', (string) $response->getContent()), true);
            $response->isNotModified($request);
        }

        return $response;
    }
}
