<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Name, e-mail address and password of the user who is signed in. */
final class AccountController
{
    public function edit(): Response
    {
        return Inertia::render('AccountPage');
    }

    public function update(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->lower()->toString()]);
        // Whoever finds an open session must not be able to guess the password here.
        $limit = "account:{$user->id}";
        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw ValidationException::withMessages(['current_password' => 'Te veel pogingen. Probeer het over een minuut opnieuw.']);
        }
        RateLimiter::hit($limit);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(12)],
        ]);

        RateLimiter::clear($limit);

        $user->name = $request->string('name')->toString();
        $user->email = $request->string('email')->toString();
        if ($request->filled('password')) {
            $user->password = $request->string('password')->toString();
            $user->setRememberToken(Str::random(60));
        }
        $user->save();
        // The session holds a fingerprint of the password (AuthenticateSession): the others end, this one goes on.
        Auth::login($user);
        $request->session()->regenerate();

        return back()->with('status', 'Je gegevens zijn opgeslagen.');
    }
}
