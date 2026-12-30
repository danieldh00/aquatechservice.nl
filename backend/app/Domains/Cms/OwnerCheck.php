<?php

namespace App\Domains\Cms;

use Illuminate\Http\Request;

/**
 * An open session is not enough for what does lasting harm: how somebody signs in, who gets the requests of visitors, and deleting
 * for good. That takes the password and, when the user has MFA, a code. Check everything else first: a code works only once.
 */
final readonly class OwnerCheck
{
    public function __construct(private Mfa $mfa) {}

    /** @param  string  $password  The name of the field; `own_password` on a screen that is not about the own account. */
    public function check(Request $request, User $user, string $password = 'own_password'): void
    {
        $request->validate([
            $password => ['required', new OwnPassword],
            'code' => [$user->hasMfa() ? 'required' : 'nullable', 'string', 'max:50'],
        ]);
        if ($user->hasMfa()) {
            $this->mfa->check($user, $request->string('code')->toString());
        }
    }
}
