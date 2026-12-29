<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\AccountMails;
use App\Domains\Cms\Mfa;
use App\Domains\Cms\OwnPassword;
use App\Domains\Cms\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Setting up MFA under Mijn profiel, and taking it off for a colleague who lost the phone and the recovery codes. */
final readonly class MfaController
{
    public const string PATH = '/profiel/mfa';

    /** The new secret, until the first code of the app is right. Only in the session that gave the password. */
    private const string SETUP = 'mfa_setup';

    /** Shows the recovery codes on the next screen, and only there. */
    private const string SHOW_CODES = 'mfa_show_codes';

    public function __construct(private Mfa $mfa, private AccountMails $mails) {}

    /** @return array{enabled: bool, recoveryLeft: int, setup: array{qr: string, key: string}|null, codes: list<string>|null} */
    public function props(Request $request, User $user): array
    {
        $secret = $this->setup($request);

        return [
            'enabled' => $user->hasMfa(),
            'recoveryLeft' => $user->recoveryCodesLeft(),
            'setup' => $secret === null ? null : ['qr' => $this->mfa->qr($user, $secret), 'key' => $secret],
            'codes' => $request->session()->get(self::SHOW_CODES) === true ? $user->mfa_recovery_codes : null,
        ];
    }

    /** Also for another phone: the old app works until the new one is confirmed. */
    public function start(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $this->confirmUser($request, $user);
        $request->session()->put(self::SETUP, Crypt::encryptString($this->mfa->newSecret()));

        return redirect(AccountController::PATH);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SETUP);

        return redirect(AccountController::PATH);
    }

    public function confirm(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:50']]);
        $secret = $this->setup($request);
        if ($secret === null) {
            return redirect(AccountController::PATH)->withErrors(['session' => 'Het instellen was verlopen. Begin opnieuw.']);
        }
        $what = $user->hasMfa() ? 'De telefoon voor MFA is gewijzigd.' : 'MFA is ingesteld.';
        $this->mfa->turnOn($user, $secret, $request->string('code')->toString());
        $request->session()->forget(self::SETUP);
        // Browsers that were remembered with only a password have to sign in again; this one goes on.
        $remembered = $request->hasCookie(Auth::guard('web')->getRecallerName());
        $user->setRememberToken(Str::random(60));
        $user->save();
        Auth::login($user, $remembered);
        $request->session()->regenerate();

        $this->mails->changed($user, $what);

        return redirect(AccountController::PATH)->with(self::SHOW_CODES, true);
    }

    public function renewCodes(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        abort_unless($user->hasMfa(), 403);
        $this->confirmUser($request, $user);
        $this->mfa->renewRecoveryCodes($user);

        return redirect(AccountController::PATH)->with(self::SHOW_CODES, true);
    }

    public function removeOfColleague(Request $request, #[CurrentUser] User $user, int $id): RedirectResponse
    {
        abort_if($id === $user->id, 403);
        $colleague = User::query()->findOrFail($id);
        $this->confirmUser($request, $user, 'own_password');
        $colleague->removeMfa();
        $colleague->unlinkMicrosoft();
        $colleague->save();
        $this->mails->changed($colleague, "{$user->name} heeft MFA van je account uitgezet. Een gekoppeld Microsoft-account is ontkoppeld.");

        return back()->with('status', "MFA van {$colleague->name} is uitgezet en een Microsoft-account is ontkoppeld. Bij de volgende keer inloggen wordt het opnieuw ingesteld.");
    }

    /** An open session is not enough to change how somebody signs in: that takes the password and, when there is one, a code. */
    public function confirmUser(Request $request, User $user, string $password = 'current_password'): void
    {
        $request->validate([
            $password => ['required', new OwnPassword],
            'code' => [$user->hasMfa() ? 'required' : 'nullable', 'string', 'max:50'],
        ]);
        if ($user->hasMfa()) {
            $this->mfa->check($user, $request->string('code')->toString());
        }
    }

    private function setup(Request $request): ?string
    {
        $secret = $request->session()->get(self::SETUP);
        try {
            return is_string($secret) ? Crypt::decryptString($secret) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
