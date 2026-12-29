<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\OwnPassword;
use App\Domains\Cms\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Name, e-mail address and password of the user who is signed in. */
final class AccountController
{
    public const string PATH = '/profiel';

    public function edit(Request $request, MfaController $mfa, MicrosoftLoginController $microsoft, #[CurrentUser] User $user): Response
    {
        return Inertia::render('AccountPage', ['mfa' => $mfa->props($request, $user), 'microsoft' => $microsoft->props($request, $user)]);
    }

    public function update(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->lower()->toString()]);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->withoutTrashed()->ignore($user->id)],
            'current_password' => ['required', new OwnPassword],
            'password' => ['nullable', 'confirmed', Password::min(12)],
        ]);

        $user->name = $request->string('name')->toString();
        $user->email = $request->string('email')->toString();
        if ($request->filled('password')) {
            $user->password = $request->string('password')->toString();
        }
        $user->save();
        // The session holds a fingerprint of the password (AuthenticateSession): the others end, this one goes on.
        Auth::login($user);
        $request->session()->regenerate();

        return back()->with('status', 'Je gegevens zijn opgeslagen.');
    }
}
