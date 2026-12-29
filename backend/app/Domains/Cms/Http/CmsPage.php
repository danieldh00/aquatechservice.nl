<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Middleware of every CMS screen: its own document and styles, no rendering on the server and nothing kept in caches. */
final class CmsPage
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::setRootView('cms');
        Inertia::disableSsr();
        // So that logging out can make the screens in the history of the browser unreadable.
        Inertia::encryptHistory();
        Inertia::share([
            'user' => static function () use ($request): ?array {
                $user = $request->user();

                return $user instanceof User ? ['name' => $user->name, 'email' => $user->email] : null;
            },
            'flash' => static fn (): mixed => $request->session()->get('status'),
        ]);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
