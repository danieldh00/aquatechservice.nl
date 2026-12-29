<?php

namespace App\Domains\Contact;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Turnstile on the contact form: keeps programs out. Off until both keys are filled in. The browser gets a token from
 * Cloudflare (frontend/src/site/turnstile.ts), and only Cloudflare can say whether that is real. When Cloudflare cannot say
 * so, the form goes through: a missed request costs more than some spam, and the limits of the form still count.
 */
final readonly class Turnstile
{
    public const string FIELD = 'cf-turnstile-response';

    /** As in turnstile.ts: a token for something else does not count. */
    private const string ACTION = 'contact';

    private const string URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private Settings $settings) {}

    /** The public key for the browser; '' when it is off. */
    public function siteKey(): string
    {
        return $this->settings->get(Settings::TURNSTILE_SECRET) === '' ? '' : $this->settings->get(Settings::TURNSTILE_KEY);
    }

    public function passes(Request $request): bool
    {
        if ($this->siteKey() === '') {
            return true;
        }
        $token = $request->input(self::FIELD);
        // Longer than Cloudflare makes them. No token at all is a question for Cloudflare too: its script may be down.
        if ($token !== null && (! is_string($token) || strlen($token) > 2048)) {
            return false;
        }
        $answer = $this->ask($this->settings->get(Settings::TURNSTILE_SECRET), $token ?? '');
        if ($answer === null || in_array('invalid-input-secret', $answer['codes'], true)) {
            Log::error('Turnstile could not check a contact form; it was let through.', ['codes' => $answer['codes'] ?? []]);

            return true;
        }

        return $answer['success'] && $answer['action'] === self::ACTION && $answer['host'] === $request->getHost();
    }

    /** Whether this is a secret key of Cloudflare; null when Cloudflare does not say. */
    public function isSecret(string $key): ?bool
    {
        $answer = $this->ask($key, 'test');

        return $answer === null ? null : ! in_array('invalid-input-secret', $answer['codes'], true);
    }

    /** @return array{success: bool, action: mixed, host: mixed, codes: array<mixed>}|null */
    private function ask(string $secret, string $token): ?array
    {
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)->withoutRedirecting()
                ->post(self::URL, ['secret' => $secret, 'response' => $token]);
        } catch (ConnectionException) {
            return null;
        }
        $success = $response->json('success');
        $codes = $response->json('error-codes');
        $codes = is_array($codes) ? $codes : [];
        if (! is_bool($success) || in_array('internal-error', $codes, true)) {
            return null;
        }

        return ['success' => $success, 'action' => $response->json('action'), 'host' => $response->json('hostname'), 'codes' => $codes];
    }
}
