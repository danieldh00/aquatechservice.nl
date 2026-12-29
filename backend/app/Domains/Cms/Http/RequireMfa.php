<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Everybody needs MFA (Daniël 2026-12-29): without it a user can sign in, but only gets to Mijn profiel to set it up. */
final class RequireMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->hasMfa()) {
            return redirect(AccountController::PATH);
        }

        /** @var Response */
        return $next($request);
    }
}
