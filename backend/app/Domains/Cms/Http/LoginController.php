<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Mfa;
use App\Domains\Cms\User;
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

    /** Whose password was right and who still has to give a code. */
    private const string PENDING = 'login_mfa';

    private const int PENDING_SECONDS = 600;

    public function show(): Response
    {
        return Inertia::render('LoginPage', ['step' => 'password']);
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

        foreach (array_keys($limits) as $key) {
            RateLimiter::clear($key);
        }
        $request->session()->regenerate();
        if ($pending !== null) {
            $request->session()->put(self::PENDING, [
                'user' => $pending->id,
                'password' => $this->fingerprint($pending),
                'remember' => $request->boolean('remember'),
                'until' => now()->getTimestamp() + self::PENDING_SECONDS,
            ]);

            return redirect('/login/code');
        }

        return redirect()->intended('/dashboard');
    }

    public function showCode(Request $request): Response|RedirectResponse
    {
        return $this->pending($request) === null ? redirect('/login') : Inertia::render('LoginPage', ['step' => 'code']);
    }

    public function storeCode(Request $request, Mfa $mfa): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:50']]);
        $user = $this->pending($request);
        if ($user === null) {
            return redirect('/login')->withErrors(['session' => 'Het inloggen duurde te lang. Begin opnieuw.']);
        }
        $mfa->check($user, $request->string('code')->toString());

        $remember = $request->session()->get(self::PENDING.'.remember') === true;
        $request->session()->forget(self::PENDING);
        Auth::login($user, $remember);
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

    /** Nobody any more when it took too long, or when the password or MFA changed in the meantime. */
    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || ! is_int($pending['until'] ?? null) || $pending['until'] < now()->getTimestamp()) {
            return null;
        }
        $user = User::query()->whereKey($pending['user'] ?? null)->first();

        return $user !== null && $user->hasMfa() && ($pending['password'] ?? null) === $this->fingerprint($user) ? $user : null;
    }

    private function fingerprint(User $user): string
    {
        return hash('sha256', $user->password);
    }
}
