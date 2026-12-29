<?php

namespace App\Domains\SearchConsole;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * Google Search Console, read only, as a service account: Google does not allow a sign-in with a code for it, and a key
 * does not expire. The account sees a property once its owner added the address of the account as a user.
 */
final readonly class SearchConsoleApi
{
    private const string URL = 'https://searchconsole.googleapis.com/';

    /** Also what the token is for. Never taken from the uploaded file: that could send the signed token elsewhere. */
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function __construct(private Settings $settings) {}

    public function email(): string
    {
        return $this->settings->get(Settings::SEARCH_KEY) === '' ? '' : $this->settings->get(Settings::SEARCH_EMAIL);
    }

    /** The property as Google names it, "sc-domain:aquatechservice.nl" for example; '' when not connected. */
    public function site(): string
    {
        return $this->email() === '' ? '' : $this->settings->get(Settings::SEARCH_SITE);
    }

    /** @throws SearchConsoleFailed when Google does not accept the key */
    public function check(string $email, #[SensitiveParameter] string $key): void
    {
        $this->token($email, $key);
    }

    /**
     * @return list<string> The properties this account may read
     *
     * @throws SearchConsoleFailed
     */
    public function sites(): array
    {
        $sites = [];
        $found = $this->all(['sites' => ['webmasters/v3/sites', null]])['sites']['siteEntry'] ?? null;
        foreach (is_array($found) ? $found : [] as $site) {
            if (is_array($site) && is_string($site['siteUrl'] ?? null) && ! in_array($site['permissionLevel'] ?? null, ['siteUnverifiedUser', 'SITE_UNVERIFIED_USER'], true)) {
                $sites[] = $site['siteUrl'];
            }
        }

        return $sites;
    }

    /**
     * Several questions about the property at once.
     *
     * @param  array<string, array<string, mixed>|null>  $queries  Bodies for searchAnalytics; null asks for the sitemaps
     * @return array<string, array<mixed>>
     *
     * @throws SearchConsoleFailed
     */
    public function ask(array $queries): array
    {
        $site = 'webmasters/v3/sites/'.rawurlencode($this->site());

        return $this->all(array_map(
            static fn (?array $body): array => $body === null ? ["{$site}/sitemaps", null] : ["{$site}/searchAnalytics/query", $body],
            $queries,
        ));
    }

    /**
     * What Google knows of these addresses. One that Google gave no answer for is left out.
     *
     * @param  array<string, string>  $urls
     * @return array<string, array<mixed>>
     *
     * @throws SearchConsoleFailed when there is no answer at all
     */
    public function inspect(array $urls): array
    {
        return $this->all(array_map(
            fn (string $url): array => ['v1/urlInspection/index:inspect', ['inspectionUrl' => $url, 'siteUrl' => $this->site(), 'languageCode' => 'nl']],
            $urls,
        ), true);
    }

    /**
     * @param  array<string, array{string, array<string, mixed>|null}>  $requests  Path and body; without a body it is a GET
     * @return array<string, array<mixed>>
     *
     * @throws SearchConsoleFailed
     */
    private function all(array $requests, bool $skipsFailed = false): array
    {
        $token = $this->token($this->email(), $this->settings->get(Settings::SEARCH_KEY));
        $responses = Http::pool(static function (Pool $pool) use ($requests, $token): void {
            foreach ($requests as $name => [$path, $body]) {
                $request = $pool->as($name)->withToken($token)->acceptJson()->asJson()->connectTimeout(5)->timeout(30)->withoutRedirecting();
                $body === null ? $request->get(self::URL.$path) : $request->post(self::URL.$path, $body);
            }
        });

        $answers = [];
        $failed = null;
        foreach (array_keys($requests) as $name) {
            $response = $responses[$name] ?? null;
            $answer = $response instanceof Response && $response->successful() ? $response->json() : null;
            if (is_array($answer)) {
                $answers[$name] = $answer;
            } else {
                $failed ??= $this->failure($response instanceof Response ? $response : null);
            }
        }
        if ($failed !== null && (! $skipsFailed || $answers === [])) {
            throw $failed;
        }

        return $answers;
    }

    /** @throws SearchConsoleFailed */
    private function token(string $email, #[SensitiveParameter] string $key): string
    {
        if ($email === '' || $key === '') {
            throw new SearchConsoleFailed('Search Console is nog niet gekoppeld.');
        }
        $encode = static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '=');
        $now = time();
        $claim = $encode('{"alg":"RS256","typ":"JWT"}').'.'.$encode(json_encode([
            'iss' => $email, 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $private = openssl_pkey_get_private($key);
        $signature = '';
        if ($private === false || ! openssl_sign($claim, $signature, $private, OPENSSL_ALGO_SHA256) || ! is_string($signature)) {
            throw new SearchConsoleFailed('De sleutel is niet te gebruiken. Maak een nieuwe.');
        }

        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $claim.'.'.$encode($signature),
            ]);
        } catch (ConnectionException) {
            throw $this->failure(null);
        }
        $token = $response->json('access_token');
        if ($response->successful() && is_string($token)) {
            return $token;
        }
        if ($response->status() === 400 || $response->status() === 401) {
            throw new SearchConsoleFailed('Google kent deze sleutel niet of niet meer. Maak een nieuwe.');
        }

        throw $this->failure($response);
    }

    private function failure(?Response $response): SearchConsoleFailed
    {
        if ($response === null) {
            return new SearchConsoleFailed('Google is niet bereikbaar. Probeer het later opnieuw.');
        }
        $status = $response->status();
        $reasons = array_filter([$response->json('error.errors.0.reason'), $response->json('error.details.0.reason'), $response->json('error.status')], is_string(...));
        Log::warning('Search Console refused a request.', ['status' => $status, 'reasons' => $reasons]);

        return new SearchConsoleFailed(match (true) {
            array_intersect(['accessNotConfigured', 'SERVICE_DISABLED'], $reasons) !== [] => 'De Search Console API staat uit in het project bij Google Cloud. Net aangezet? Wacht dan een paar minuten.',
            $status === 429, array_intersect(['quotaExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'], $reasons) !== [] => 'Google neemt nu even geen vragen meer aan. Probeer het later opnieuw.',
            $status === 403 => 'Het account van de website mag dit niet zien. Controleer de machtiging in Search Console.',
            default => "Google gaf een fout ({$status}). Probeer het later opnieuw.",
        });
    }
}
