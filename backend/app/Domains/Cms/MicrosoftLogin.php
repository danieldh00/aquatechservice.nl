<?php

namespace App\Domains\Cms;

use App\Domains\Mail\MailFailed;
use App\Domains\Settings\Settings;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Signing in with an account of our own Microsoft 365 (OpenID Connect, authorization code with PKCE), through the app
 * registration that GraphSetup makes. It only tells who somebody is at Microsoft; which user that is comes from the link
 * that the user made under Mijn profiel, never from an e-mail address.
 *
 * MFA is up to Microsoft 365 here (Daniël 2026-12-29: signing in once is enough), also when somebody was signed in there already.
 */
final readonly class MicrosoftLogin
{
    public const string CALLBACK = '/login/microsoft/terug';

    private const string KEY = 'microsoft_login';

    private const int SECONDS = 900;

    private const string GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D';

    public function __construct(private Settings $settings, private Session $session) {}

    /**
     * Where Microsoft may send somebody back to: every address of this site. Microsoft only takes https.
     *
     * @return list<string>
     */
    public static function callbacks(): array
    {
        $url = config()->string('app.url');
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return [];
        }
        $hosts = config()->array('site.hosts');

        return array_values(array_map(
            static fn (mixed $host): string => 'https://'.(is_string($host) ? $host : '').self::CALLBACK,
            in_array($host, $hosts, true) ? $hosts : [$host],
        ));
    }

    /** Whether the app registration knows the address where the user is now. */
    public function isReady(string $host): bool
    {
        foreach ([Settings::TENANT_ID, Settings::CLIENT_ID, Settings::CLIENT_SECRET] as $name) {
            if ($this->settings->get($name) === '') {
                return false;
            }
        }

        return in_array($this->callback($host), Settings::addresses($this->settings->get(Settings::LOGIN_CALLBACKS)), true);
    }

    /**
     * The address at Microsoft to go to.
     *
     * @param  int|null  $linkTo  The user who links the account; null for signing in.
     */
    public function start(string $host, ?int $linkTo = null): string
    {
        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $this->session->put(self::KEY, [
            'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'link' => $linkTo, 'until' => now()->getTimestamp() + self::SECONDS,
        ]);

        return $this->address('authorize').'?'.http_build_query([
            'client_id' => $this->settings->get(Settings::CLIENT_ID),
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => $this->callback($host),
            'scope' => 'openid profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Who came back from Microsoft. Works once per start().
     *
     * @param  array{state: string, code: string, error: string}  $answer
     * @return array{tenant: string, id: string, name: string, link: int|null}
     *
     * @throws MailFailed
     */
    public function finish(string $host, #[\SensitiveParameter] array $answer): array
    {
        $started = $this->session->pull(self::KEY);
        $state = data_get($started, 'state');
        $nonce = data_get($started, 'nonce');
        $verifier = data_get($started, 'verifier');
        $until = data_get($started, 'until');
        $link = data_get($started, 'link');
        if (! is_string($state) || ! is_string($nonce) || ! is_string($verifier) || ! is_int($until)
            || $until < now()->getTimestamp() || ! hash_equals($state, $answer['state'])) {
            throw new MailFailed('Het inloggen bij Microsoft was verlopen. Begin opnieuw.');
        }
        if ($answer['error'] !== '' || $answer['code'] === '') {
            throw new MailFailed($this->problem($answer['error']));
        }
        $claims = $this->claims($this->idToken($host, $answer['code'], $verifier));

        $tenant = strtolower($this->settings->get(Settings::TENANT_ID));
        $id = $claims['oid'] ?? null;
        $expires = $claims['exp'] ?? null;
        if (($claims['aud'] ?? null) !== $this->settings->get(Settings::CLIENT_ID)
            || ($claims['tid'] ?? null) !== $tenant
            || ($claims['iss'] ?? null) !== "https://login.microsoftonline.com/{$tenant}/v2.0"
            || ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])
            || ! is_int($expires) || $expires < now()->getTimestamp() - 60
            || ! is_string($id) || preg_match(self::GUID, $id) !== 1) {
            throw new MailFailed('Microsoft gaf een onverwacht antwoord. Probeer het opnieuw.');
        }
        // A guest has an id in our Microsoft 365 too, but the account is of somebody else, with the MFA of somebody else.
        $home = $claims['idp'] ?? $claims['iss'];
        if (in_array($claims['acct'] ?? 0, [1, '1'], true) || ! is_string($home) || ! str_contains($home, "/{$tenant}/")) {
            throw new MailFailed('Dit is een gastaccount. Inloggen kan alleen met een eigen account van onze Microsoft 365.');
        }
        $name = $claims['preferred_username'] ?? $claims['name'] ?? null;

        return [
            'tenant' => $tenant,
            'id' => $id,
            'name' => Str::limit(is_string($name) ? $name : 'onbekend', 200),
            'link' => is_int($link) ? $link : null,
        ];
    }

    private function idToken(string $host, #[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier): string
    {
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->post($this->address('token'), [
                'grant_type' => 'authorization_code',
                'client_id' => $this->settings->get(Settings::CLIENT_ID),
                'client_secret' => $this->settings->get(Settings::CLIENT_SECRET),
                'code' => $code,
                'code_verifier' => $verifier,
                'redirect_uri' => $this->callback($host),
                'scope' => 'openid profile',
            ]);
        } catch (ConnectionException) {
            throw new MailFailed('Microsoft is niet bereikbaar vanaf de server. Log in met je wachtwoord.');
        }
        $token = $response->json('id_token');
        if (! $response->successful() || ! is_string($token)) {
            $error = $response->json('error');
            throw new MailFailed($this->problem(is_string($error) ? $error : ''));
        }

        return $token;
    }

    /**
     * The signature is not checked: the token comes straight from Microsoft over TLS, not through the browser (OpenID Connect
     * Core, 3.1.3.7, point 6).
     *
     * @return array<mixed>
     */
    private function claims(#[\SensitiveParameter] string $token): array
    {
        $payload = base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/'), true);
        $claims = json_decode($payload === false ? '' : $payload, true);

        return is_array($claims) ? $claims : [];
    }

    private function problem(string $error): string
    {
        return match ($error) {
            'access_denied' => 'Het inloggen bij Microsoft is afgebroken of geweigerd.',
            'consent_required', 'interaction_required' => 'Er is eerst toestemming van een beheerder van Microsoft 365 nodig.',
            'invalid_client' => 'Het clientgeheim van de koppeling werkt niet meer. Log in met je wachtwoord en koppel Microsoft 365 opnieuw onder Instellingen.',
            default => 'Het inloggen bij Microsoft is niet gelukt. Probeer het opnieuw of log in met je wachtwoord.',
        };
    }

    private function address(string $step): string
    {
        return "https://login.microsoftonline.com/{$this->settings->get(Settings::TENANT_ID)}/oauth2/v2.0/{$step}";
    }

    private function callback(string $host): string
    {
        return "https://{$host}".self::CALLBACK;
    }
}
