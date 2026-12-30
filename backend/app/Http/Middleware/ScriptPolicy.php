<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the browser which scripts belong to the site, so that nothing inside a text of the admin can run as one. Only about scripts:
 * the texts of the old site have styles and pictures of their own.
 *
 * A new service with a script needs its address here. Scripts in the templates themselves do not run; put them in the frontend.
 */
final class ScriptPolicy
{
    private const array SCRIPTS = [
        "'self'",
        // The measurements, after the visitor agreed (frontend/src/site/measuring.ts).
        'https://www.googletagmanager.com',
        'https://*.clarity.ms',
        // The contact form (frontend/src/site/turnstile.ts).
        'https://challenges.cloudflare.com',
        // Cloudflare itself puts this one in the page.
        'https://static.cloudflareinsights.com',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        // Vite has the scripts at an address of its own while somebody is developing.
        if (str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') && ! $response->headers->has('Content-Security-Policy') && ! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', 'script-src '.implode(' ', self::SCRIPTS)."; object-src 'none'; base-uri 'self'");
        }

        return $response;
    }
}
