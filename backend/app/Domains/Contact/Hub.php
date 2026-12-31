<?php

namespace App\Domains\Contact;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * The AquaTech Hub, where the staff handle the requests. This site only knows its address and a token that can add a request
 * and nothing else. Off until both are filled in; the mail about a request goes out either way.
 */
final readonly class Hub
{
    /** The address of the Hub always ends with this. */
    public const string PATH = '/api/site-inquiries/aquatechservice';

    /** Why a request stays here for good; the next attempt gives the same answer. */
    public const string REFUSED = 'De Hub neemt deze aanvraag niet aan.';

    public function __construct(private Settings $settings) {}

    public function isOn(): bool
    {
        return $this->settings->get(Settings::HUB_ADDRESS) !== '' && $this->settings->get(Settings::HUB_TOKEN) !== '';
    }

    /** Null when the Hub is there and knows the token; an empty request makes nothing there. */
    public function problem(string $address, string $token): ?string
    {
        try {
            $answer = Http::acceptJson()->withToken($token)->connectTimeout(5)->timeout(15)->withoutRedirecting()->post($address);
        } catch (ConnectionException) {
            return 'De Hub geeft geen antwoord op dit adres.';
        }

        return $answer->status() === 422 ? null : self::explain($answer);
    }

    /**
     * Passes on a request and keeps its number there.
     *
     * @throws HubFailed
     */
    public function send(ContactRequest $request): void
    {
        $call = Http::acceptJson()->withToken($this->settings->get(Settings::HUB_TOKEN))->connectTimeout(5)->timeout(60)->withoutRedirecting()->asMultipart();
        $photo = $request->photo === null ? null : Storage::disk('local')->get($request->photo);
        if ($photo !== null) {
            $call->attach('photo', $photo, 'foto.'.pathinfo((string) $request->photo, PATHINFO_EXTENSION));
        }
        try {
            $answer = $call->post($this->settings->get(Settings::HUB_ADDRESS), array_filter([
                'key' => $request->hub_key,
                'kind' => 'aanvraag',
                'name' => $request->fullName(),
                'email' => $request->email,
                'phone' => $request->phone,
                'address' => $request->address,
                'message' => $request->message,
                'sent_at' => $request->created_at?->toIso8601String(),
            ], static fn (?string $value): bool => $value !== null && $value !== ''));
        } catch (ConnectionException) {
            throw new HubFailed('De Hub geeft geen antwoord.', isDown: true);
        }
        $number = $answer->json('number');
        if (! in_array($answer->status(), [200, 201], true) || ! is_string($number) || $number === '') {
            // Only a refusal of this one request says nothing about the next.
            throw new HubFailed(self::explain($answer), isDown: $answer->status() !== 422);
        }
        $request->update(['hub_number' => mb_substr($number, 0, 40), 'hub_error' => null, 'hub_due_at' => null]);
    }

    private static function explain(Response $answer): string
    {
        return match (true) {
            $answer->status() === 401 => 'De Hub kent het token niet. Maak in de Hub een nieuw token.',
            $answer->status() === 422 => self::REFUSED,
            $answer->status() === 429 => 'De Hub krijgt nu te veel aanvragen.',
            default => "De Hub geeft een fout ({$answer->status()}).",
        };
    }
}
