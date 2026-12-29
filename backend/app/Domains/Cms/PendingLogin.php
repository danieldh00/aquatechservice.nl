<?php

namespace App\Domains\Cms;

use Illuminate\Contracts\Session\Session;

/** Whose password or Microsoft account was right and who still has to give a code, kept in the session. */
final readonly class PendingLogin
{
    private const string KEY = 'login_mfa';

    private const int SECONDS = 600;

    public function __construct(private Session $session) {}

    public function start(User $user, bool $remember = false, bool $viaMicrosoft = false): void
    {
        $this->session->put(self::KEY, [
            'user' => $user->id,
            'password' => $this->fingerprint($user),
            'remember' => $remember,
            'microsoft' => $viaMicrosoft,
            'until' => now()->getTimestamp() + self::SECONDS,
        ]);
    }

    /** Nobody any more when it took too long, or when the password or MFA changed in the meantime. */
    public function user(): ?User
    {
        $pending = $this->session->get(self::KEY);
        if (! is_array($pending) || ! is_int($pending['until'] ?? null) || $pending['until'] < now()->getTimestamp()) {
            return null;
        }
        $user = User::query()->whereKey($pending['user'] ?? null)->first();

        return $user !== null && $user->hasMfa() && ($pending['password'] ?? null) === $this->fingerprint($user) ? $user : null;
    }

    public function remember(): bool
    {
        return $this->session->get(self::KEY.'.remember') === true;
    }

    public function viaMicrosoft(): bool
    {
        return $this->session->get(self::KEY.'.microsoft') === true;
    }

    public function end(): void
    {
        $this->session->forget(self::KEY);
    }

    private function fingerprint(User $user): string
    {
        return hash('sha256', $user->password);
    }
}
