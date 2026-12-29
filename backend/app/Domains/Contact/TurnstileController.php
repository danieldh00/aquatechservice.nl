<?php

namespace App\Domains\Contact;

use App\Domains\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The screen with the keys of Turnstile. With wrong keys no visitor could send the form, so only keys that just worked are saved. */
final readonly class TurnstileController
{
    public const string PATH = '/instellingen/turnstile';

    public function __construct(private Turnstile $turnstile) {}

    public function show(Request $request): Response
    {
        return Inertia::render('TurnstilePage', [
            'path' => self::PATH,
            'host' => $request->getHost(),
            // Public: it is on every page of the site.
            'siteKey' => $this->turnstile->siteKey(),
            'problem' => $this->turnstile->problem(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $request->validate([
            Settings::TURNSTILE_KEY => ['required', 'string', 'regex:/^[\w-]{10,100}$/D'],
            Settings::TURNSTILE_SECRET => ['required', 'string', 'regex:/^[\w-]{10,200}$/D', 'different:'.Settings::TURNSTILE_KEY],
            Turnstile::FIELD => ['nullable', 'string', 'max:'.Turnstile::MAX_LENGTH],
        ], attributes: [Settings::TURNSTILE_KEY => 'Sitesleutel', Settings::TURNSTILE_SECRET => 'Geheime sleutel']);

        $token = $request->string(Turnstile::FIELD)->toString();
        if ($token === '') {
            return back()->withErrors(['test' => "De proef met de sitesleutel is niet gelukt. Controleer de sitesleutel en of {$request->getHost()} bij het widget staat."]);
        }
        $secret = $request->string(Settings::TURNSTILE_SECRET)->toString();
        $works = $this->turnstile->check($secret, $token, $request->getHost());
        if ($works !== true) {
            return back()->withErrors(['test' => $works === null
                ? 'Cloudflare kent de geheime sleutel niet, of geeft nu geen antwoord. Controleer de sleutel en probeer het over een minuut opnieuw.'
                : 'De twee sleutels horen niet bij hetzelfde widget. Kopieer ze opnieuw uit Cloudflare.']);
        }
        $this->turnstile->save($request->string(Settings::TURNSTILE_KEY)->toString(), $secret);

        return back()->with('status', 'De sleutels werken en zijn opgeslagen. Turnstile staat aan.');
    }

    public function remove(): RedirectResponse
    {
        $this->turnstile->save('', '');

        return back()->with('status', 'Turnstile staat uit. Het formulier werkt zonder deze controle.');
    }
}
