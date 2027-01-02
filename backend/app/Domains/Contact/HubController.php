<?php

namespace App\Domains\Contact;

use App\Domains\Cms\AccountMails;
use App\Domains\Cms\OwnerCheck;
use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The screen with the connection to the Hub. The requests of visitors go there, so it takes the password and a code. */
final readonly class HubController
{
    public const string PATH = '/instellingen/hub';

    public function __construct(private Settings $settings, private Hub $hub, private HubQueue $queue, private HubFigures $figures) {}

    public function show(): Response
    {
        return Inertia::render('HubPage', [
            'path' => self::PATH,
            'isOn' => $this->hub->isOn(),
            'address' => $this->settings->get(Settings::HUB_ADDRESS),
            'late' => $this->queue->late(),
        ]);
    }

    /** Only a connection that just worked is saved. */
    public function save(Request $request, #[CurrentUser] User $user, OwnerCheck $owner, AccountMails $mails): RedirectResponse
    {
        $request->validate([
            Settings::HUB_ADDRESS => ['required', 'string', 'max:200', 'regex:#^https://[a-z0-9.-]+\.[a-z]{2,}'.preg_quote(Hub::PATH, '#').'$#D'],
            Settings::HUB_TOKEN => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
        ], [
            Settings::HUB_ADDRESS.'.regex' => 'Kopieer het hele adres uit de Hub. Het begint met https:// en eindigt op '.Hub::PATH.'.',
            Settings::HUB_TOKEN.'.regex' => 'Kopieer het hele token uit de Hub, zonder spaties.',
        ], [Settings::HUB_ADDRESS => 'Adres', Settings::HUB_TOKEN => 'Token']);
        $owner->check($request, $user);

        $address = $request->string(Settings::HUB_ADDRESS)->toString();
        $token = $request->string(Settings::HUB_TOKEN)->toString();
        $problem = $this->hub->problem($address, $token);
        if ($problem !== null) {
            throw ValidationException::withMessages(['test' => $problem]);
        }
        $old = $this->settings->get(Settings::HUB_ADDRESS);
        $since = $this->settings->get(Settings::HUB_SINCE);
        // With another token, or on again, the requests that were waiting still go; a first connection starts with the next request.
        $this->settings->save([Settings::HUB_ADDRESS => $address, Settings::HUB_TOKEN => $token, Settings::HUB_SINCE => $since === '' ? now()->toIso8601String() : $since]);
        $this->queue->retryNow();
        $this->figures->soon();
        if ($old !== $address) {
            $mails->hubConnected($user, (string) parse_url($address, PHP_URL_HOST));
        }

        return back()->with('status', 'De koppeling werkt en is opgeslagen. Nieuwe aanvragen gaan nu ook naar de Hub.');
    }

    /** Stops nothing that matters for long: the mails go on, and what comes in meanwhile still goes after a new connection. */
    public function remove(#[CurrentUser] User $user, AccountMails $mails): RedirectResponse
    {
        if ($this->hub->isOn()) {
            $mails->hubDisconnected($user);
        }
        $this->settings->save([Settings::HUB_ADDRESS => '', Settings::HUB_TOKEN => '']);

        return back()->with('status', 'De koppeling met de Hub is uit. Aanvragen komen nog wel per mail en in dit beheer.');
    }
}
