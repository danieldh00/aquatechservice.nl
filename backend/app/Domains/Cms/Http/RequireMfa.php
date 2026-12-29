<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\User;
use Closure;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everybody needs MFA (Daniël 2026-12-29): without it a user can sign in, but only gets to Mijn profiel to set it up.
 *
 * With it, a session only counts when it was signed in with the MFA that the user has now. So turning it on, or changing
 * the phone, ends the sessions of before.
 */
final class RequireMfa
{
    private const string MARK = 'mfa_passed';

    /**
     * For every sign-in. A user with MFA is only signed in after the code, at Microsoft (which asks for MFA itself), or by the cookie of
     * "Ingelogd blijven", which is given after the code and ends when MFA changes.
     */
    public static function remember(Login $login): void
    {
        if ($login->user instanceof User) {
            Session::put(self::MARK, $login->user->mfaMark());
        }
    }

    /** @param  string  $open  "setup" for the addresses that also work without MFA */
    public function handle(Request $request, Closure $next, string $open = ''): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->hasMfa() && Session::get(self::MARK) !== $user->mfaMark()) {
            Auth::guard('web')->logoutCurrentDevice();
            Session::invalidate();
            Session::regenerateToken();
            abort_if($request->expectsJson(), 401);

            return redirect('/login')->withErrors(['session' => 'Log opnieuw in: de MFA van dit account is gewijzigd.']);
        }
        if ($user instanceof User && ! $user->hasMfa() && $open !== 'setup') {
            abort_if($request->expectsJson(), 403);

            return redirect(AccountController::PATH);
        }

        /** @var Response */
        return $next($request);
    }
}
