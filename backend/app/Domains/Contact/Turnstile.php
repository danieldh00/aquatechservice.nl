<?php

namespace App\Domains\Contact;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

    /** The longest token that Cloudflare makes. */
    public const int MAX_LENGTH = 2048;

    /** As in turnstile.ts: a token for something else does not count. */
    private const string ACTION = 'contact';

    private const string URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** While this is in the cache Cloudflare is not asked, so that visitors do not each wait for an answer that does not come. */
    private const string DOWN = 'turnstile.down';

    private const int PAUSE = 60;

    /** When a form was last let through unchecked, for the screen in the admin. */
    private const string PROBLEM = 'turnstile.problem';

    private const int WEEK = 604800;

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
        $token = $request->input(self::FIELD) ?? '';
        if (! is_string($token) || strlen($token) > self::MAX_LENGTH) {
            return false;
        }

        // No token at all is a question for Cloudflare too: when it is down, its script in the browser is as well.
        return $this->check($this->settings->get(Settings::TURNSTILE_SECRET), $token, $request->getHost()) ?? $this->letThrough();
    }

    /** Whether the token is real and made for this form on this host; null when Cloudflare cannot say, or refuses the secret. */
    public function check(string $secret, string $token, string $host): ?bool
    {
        if (Cache::has(self::DOWN)) {
            return null;
        }
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)->withoutRedirecting()
                ->post(self::URL, ['secret' => $secret, 'response' => $token]);
        } catch (ConnectionException) {
            $response = null;
        }
        $success = $response?->json('success');
        if ($response === null || ! is_bool($success)) {
            Cache::put(self::DOWN, true, self::PAUSE);

            return null;
        }
        $codes = $response->json('error-codes');
        foreach (is_array($codes) ? $codes : [] as $code) {
            if (in_array($code, ['invalid-input-secret', 'missing-input-secret', 'internal-error'], true)) {
                return null;
            }
        }

        return $success && $response->json('action') === self::ACTION && $response->json('hostname') === $host;
    }

    /** When it last could not check a form, or null. */
    public function problem(): ?string
    {
        $at = Cache::get(self::PROBLEM);

        return is_string($at) ? $at : null;
    }

    public function save(string $siteKey, string $secret): void
    {
        $this->settings->save([Settings::TURNSTILE_KEY => $siteKey, Settings::TURNSTILE_SECRET => $secret]);
        Cache::forget(self::PROBLEM);
    }

    private function letThrough(): true
    {
        Log::error('Turnstile could not check a contact form; it was let through.');
        Cache::put(self::PROBLEM, now()->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i'), self::WEEK);

        return true;
    }
}
