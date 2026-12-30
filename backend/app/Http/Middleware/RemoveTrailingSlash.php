<?php

namespace App\Http\Middleware;

use App\Domains\Site\LocationAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** /contact/ goes to /contact for good, as the web server of the old site did. */
final class RemoveTrailingSlash
{
    public function handle(Request $request, Closure $next): Response
    {
        $address = $request->getRequestUri();
        $path = strtok($address, '?');
        if (! $request->isMethodSafe() || $path === false || trim($path, '/') === '' || ! str_ends_with($path, '/')
            // These redirect themselves; that would be two in a row.
            || str_starts_with($path, '/'.LocationAddress::OLD_FOLDER.'/')) {
            /** @var Response */
            return $next($request);
        }

        // One slash in front: //example.com would be another site.
        return new RedirectResponse('/'.trim($path, '/').substr($address, strlen($path)), 301);
    }
}
