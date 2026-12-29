<?php

namespace App\Domains\Cms\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LoginController
{
    /** Wrong passwords per minute, for one address and for one account from any address. */
    private const int ATTEMPTS = 5;

    private const int ATTEMPTS_PER_ACCOUNT = 20;

    public function show(): Response
    {
        return Inertia::render('LoginPage');
    }

    public function store(Request $request): RedirectResponse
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
        ];
        foreach ($limits as $key => $attempts) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                $seconds = RateLimiter::availableIn($key);
                throw ValidationException::withMessages(['email' => "Te veel pogingen. Probeer het over {$seconds} seconden opnieuw."]);
            }
        }

        $credentials = ['email' => $email, 'password' => $request->string('password')->toString()];
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key);
            }
            throw ValidationException::withMessages(['email' => 'Deze combinatie van e-mailadres en wachtwoord klopt niet.']);
        }

        foreach (array_keys($limits) as $key) {
            RateLimiter::clear($key);
        }
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
