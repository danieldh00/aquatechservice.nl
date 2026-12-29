<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\AccountMails;
use App\Domains\Cms\MicrosoftLogin;
use App\Domains\Cms\PendingLogin;
use App\Domains\Cms\User;
use App\Domains\Mail\MailFailed;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Signing in with Microsoft, and linking a Microsoft account to a user who is signed in. */
final readonly class MicrosoftLoginController
{
    /** Under Mijn profiel. */
    public const string LINK = '/profiel/microsoft';

    public function __construct(private MicrosoftLogin $microsoft, private MfaController $mfa, private AccountMails $mails) {}

    /** @return array{ready: bool, name: string|null} */
    public function props(Request $request, User $user): array
    {
        return ['ready' => $this->microsoft->isReady($request->getHost()), 'name' => $user->microsoft_id === null ? null : $user->microsoft_name];
    }

    public function start(Request $request): RedirectResponse
    {
        if (! $this->microsoft->isReady($request->getHost())) {
            return $this->refuse('/login', 'Inloggen met Microsoft is nog niet ingesteld.');
        }

        return redirect()->away($this->microsoft->start($request->getHost()));
    }

    /** Takes the password and a code, or an open session would be enough to link the account of somebody else. */
    public function link(Request $request, #[CurrentUser] User $user): Response
    {
        abort_unless($user->hasMfa() && $this->microsoft->isReady($request->getHost()), 403);
        $this->mfa->confirmUser($request, $user);

        return Inertia::location($this->microsoft->start($request->getHost(), $user->id));
    }

    public function unlink(#[CurrentUser] User $user): RedirectResponse
    {
        $user->unlinkMicrosoft();
        $user->save();

        return redirect(AccountController::PATH)->with('status', 'Het Microsoft-account is ontkoppeld.');
    }

    /** Where Microsoft sends the browser back to. */
    public function finish(Request $request, PendingLogin $pending): RedirectResponse
    {
        $back = Auth::check() ? AccountController::PATH : '/login';
        try {
            // Anybody can open this address, also with a list in it.
            $given = static fn (string $name): string => is_string($value = $request->query($name)) ? $value : '';
            $account = $this->microsoft->finish($request->getHost(), ['state' => $given('state'), 'code' => $given('code'), 'error' => $given('error')]);
        } catch (MailFailed $failed) {
            return $this->refuse($back, $failed->getMessage());
        }
        if ($account['link'] !== null) {
            return $this->saveLink($request, $account);
        }

        $user = User::query()->where('microsoft_tenant_id', $account['tenant'])->where('microsoft_id', $account['id'])->first();
        if ($user === null) {
            return $this->refuse($back, 'Dit Microsoft-account is nog niet gekoppeld. Log in met je wachtwoord en koppel het onder Mijn profiel.');
        }
        $request->session()->regenerate();
        // Without MFA at Microsoft the site asks for its own code.
        if (! $account['mfa'] && $user->hasMfa()) {
            $pending->start($user, viaMicrosoft: true);

            return redirect('/login/code');
        }
        Auth::login($user);

        return redirect()->intended('/dashboard');
    }

    /** @param  array{tenant: string, id: string, name: string, mfa: bool, link: int|null}  $account */
    private function saveLink(Request $request, array $account): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User || $user->id !== $account['link']) {
            return $this->refuse('/login', 'Je was niet meer ingelogd. Log in en koppel het account opnieuw.');
        }
        $user->microsoft_tenant_id = $account['tenant'];
        $user->microsoft_id = $account['id'];
        $user->microsoft_name = $account['name'];
        try {
            DB::transaction(static fn (): bool => $user->save());
        } catch (UniqueConstraintViolationException) {
            return $this->refuse(AccountController::PATH, 'Dit Microsoft-account is al gekoppeld aan een andere gebruiker.');
        }
        $this->mails->changed($user, "Microsoft-account {$account['name']} is gekoppeld. Daarmee kan nu worden ingelogd.");

        return redirect(AccountController::PATH)->with('status', "Gekoppeld aan {$account['name']}. Je kunt voortaan inloggen met Microsoft.");
    }

    private function refuse(string $path, string $message): RedirectResponse
    {
        return redirect($path)->withErrors(['session' => $message]);
    }
}
