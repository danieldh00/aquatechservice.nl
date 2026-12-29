<?php

namespace App\Domains\Cms;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** The password of who is signed in. Whoever finds an open session must not be able to guess it: five tries a minute. */
final class OwnPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = Auth::user();
        $limit = 'own-password:'.Auth::id();
        if (RateLimiter::tooManyAttempts($limit, 5)) {
            $fail('Te veel pogingen. Probeer het over een minuut opnieuw.');

            return;
        }
        RateLimiter::hit($limit);
        if ($user === null || ! is_string($value) || ! Hash::check($value, $user->getAuthPassword())) {
            $fail('validation.current_password')->translate();

            return;
        }
        RateLimiter::clear($limit);
    }
}
