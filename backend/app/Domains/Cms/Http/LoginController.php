<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Mfa;
use App\Domains\Cms\MicrosoftLogin;
use App\Domains\Cms\PendingLogin;
use App\Domains\Cms\User;
use App\Support\VisitorNetwork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LoginController
{
    /** Wrong passwords per minute: for one account from one address, for one account from any address, and for one visitor. */
    private const int ATTEMPTS = 5;

    private const int ATTEMPTS_PER_ACCOUNT = 20;

    private const int ATTEMPTS_PER_VISITOR = 30;

    public function show(Request $request, MicrosoftLogin $microsoft): Response
    {
        return Inertia::render('LoginPage', ['step' => 'password', 'microsoft' => $microsoft->isReady($request->getHost())]);
    }

    public function store(Request $request, PendingLogin $pendingLogin): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['boolean'],
        ]);
        $email = $request->string('email')->lower()->toString();
        $limits = [
            'login:'.sha1("{$email}|{$request->ip()}") => self::ATTEMPTS,
            'login:'.sha1($email) => self::ATTEMPTS_PER_ACCOUNT,
            'login-from:'.VisitorNetwork::of($request) => self::ATTEMPTS_PER_VISITOR,
        ];
        foreach ($limits as $key => $attempts) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                $seconds = RateLimiter::availableIn($key);
                throw ValidationException::withMessages(['email' => "Te veel pogingen. Probeer het over {$seconds} seconden opnieuw."]);
            }
        }

        $credentials = ['email' => $email, 'password' => $request->string('password')->toString()];
        $pending = null;
        $signedIn = Auth::attemptWhen($credentials, static function (User $user) use (&$pending): bool {
            $pending = $user->hasMfa() ? $user : null;

            return $pending === null;
        }, $request->boolean('remember'));
        if (! $signedIn && $pending === null) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key);
            }
            throw ValidationException::withMessages(['email' => 'Deze combinatie van e-mailadres en wachtwoord klopt niet.']);
        }

        // Not the one of the visitor: that would start again with every good password in between.
        foreach (array_slice(array_keys($limits), 0, 2) as $key) {
            RateLimiter::clear($key);
        }
        $request->session()->regenerate();
        if ($pending !== null) {
            $pendingLogin->start($pending, $request->boolean('remember'));

            return redirect('/login/code');
        }

        return redirect()->intended('/dashboard');
    }

    public function showCode(PendingLogin $pending): Response|RedirectResponse
    {
        return $pending->user() === null ? redirect('/login') : Inertia::render('LoginPage', ['step' => 'code', 'microsoft' => false]);
    }

    public function storeCode(Request $request, Mfa $mfa, PendingLogin $pending): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:50']]);
        $user = $pending->user();
        if ($user === null) {
            return redirect('/login')->withErrors(['session' => 'Het inloggen duurde te lang. Begin opnieuw.']);
        }
        $mfa->check($user, $request->string('code')->toString());

        $remember = $pending->remember();
        $pending->end();
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    /** Asked now and then while a screen has something that is not saved (frontend/src/cms/unsaved.ts): it keeps the session going. */
    public function alive(): HttpResponse
    {
        return response()->noContent();
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // The Back button must not show the last screens any more.
        Inertia::clearHistory();

        return redirect('/login');
    }
}
