<?php

namespace App\Domains\Mail;

use App\Domains\Cms\MicrosoftLogin;
use App\Domains\Settings\Settings;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Connects Microsoft 365 with one sign-in, as the Aquatech Hub does. The administrator signs in at Microsoft with a code
 * (device code flow); this class then makes the app registration, its permission Mail.Send and a client secret, and
 * saves them in the settings. The same app lets users of the CMS sign in with Microsoft (MicrosoftLogin).
 *
 * Mail.Send in Entra ID is for every mailbox. To mail from only the mailbox of the sender there is an app of its own, that gets
 * nothing there: its permission is a role in Exchange Online, which adds up to what an app has in Entra ID. Only the beta of
 * Microsoft Graph can give that role, so when it does not, commands() has the same for Exchange Online PowerShell. The site
 * changes over to that app when it works (LimitedConnection).
 *
 * The sign-in is only used for this. Until it is done it waits in the cache, encrypted, for at most fifteen minutes and
 * only for the user who started it.
 */
final readonly class GraphSetup
{
    private const string LOGIN = 'https://login.microsoftonline.com/organizations/oauth2/v2.0';

    private const string GRAPH = 'https://graph.microsoft.com/v1.0';

    /** Of Microsoft itself: "Microsoft Graph Command Line Tools", made for signing in with permissions like these. */
    private const string CLIENT = '14d82eec-204b-4c2f-b7e8-296a70dab67e';

    private const array SCOPES = ['Application.ReadWrite.All', 'AppRoleAssignment.ReadWrite.All', 'Organization.Read.All'];

    /** Also needed for an app for one mailbox. The app itself never gets these. */
    private const array EXCHANGE_SCOPES = ['User.ReadBasic.All', 'RoleManagement.ReadWrite.Exchange'];

    /** How often finish() waits for Exchange Online to know a new app. */
    private const int EXCHANGE_TRIES = 8;

    private const string GRAPH_APP_ID = '00000003-0000-0000-c000-000000000000';

    public const string APP_NAME = 'Website aquatechservice.nl mail';

    /** Marks an app that was made here. An app with only the same name is never touched. */
    public const string APP_TAG = 'aquatechservice-site-mail';

    private const int SESSION_SECONDS = 900;

    /** The longest that Entra ID gives by default. */
    private const int SECRET_MONTHS = 24;

    private const string GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';

    /** The sender goes into a command, so no quotes, spaces or dollar signs. */
    public const string PLAIN_ADDRESS = '/^[a-z0-9][a-z0-9._+-]*@[a-z0-9.-]+$/iD';

    public function __construct(private Settings $settings, private LimitedConnection $limited) {}

    /**
     * Asks Microsoft for a code to sign in with. A sign-in of this user that was still open ends.
     *
     * @return array{code: string, url: string, seconds: int, interval: int}
     *
     * @throws MailFailed
     */
    public function start(int $user, string $sender, bool $limited): array
    {
        $response = $this->send(static fn (): Response => Http::asForm()->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->post(self::LOGIN.'/devicecode', [
            'client_id' => self::CLIENT,
            'scope' => implode(' ', array_map(static fn (string $scope): string => 'https://graph.microsoft.com/'.$scope, [...self::SCOPES, ...($limited ? self::EXCHANGE_SCOPES : [])])),
        ]));
        if (! $response->successful()) {
            throw new MailFailed($this->loginProblem($response));
        }
        $deviceCode = $this->text($response, 'device_code');
        $code = $this->text($response, 'user_code');
        $url = $this->text($response, 'verification_uri');
        // The administrator opens this address and signs in there.
        if ($deviceCode === '' || $code === '' || preg_match('#^https://([a-z0-9-]+\.)*microsoft(online)?\.com/#', $url) !== 1) {
            throw new MailFailed('Microsoft gaf geen inlogcode.');
        }
        $interval = max(5, $response->fluent()->integer('interval'));
        $seconds = min(self::SESSION_SECONDS, max(60, $response->fluent()->integer('expires_in', self::SESSION_SECONDS)));
        $this->keep($user, ['sender' => $sender, 'limited' => $limited, 'device_code' => $deviceCode, 'token' => '', 'tries' => 0], $seconds);

        return ['code' => $code, 'url' => $url, 'seconds' => $seconds, 'interval' => $interval];
    }

    /**
     * Asks once whether the administrator has signed in, and if so makes and saves the connection.
     *
     * @return bool False while Microsoft still waits for the sign-in, or does not know the new app everywhere yet.
     *
     * @throws MailFailed
     */
    public function finish(int $user): bool
    {
        // Two screens of one user must not both make a secret.
        $lock = Cache::lock("graph-setup-busy:{$user}", 120);
        if (! $lock->get()) {
            return false;
        }
        try {
            $session = $this->session($user) ?? throw new MailFailed('De inlogcode is verlopen. Begin opnieuw.');
            if ($session['token'] === '') {
                $token = $this->token($user, $session['device_code']);
                if ($token === null) {
                    return false;
                }
                // Kept for when a step after this fails: trying again then needs no new sign-in.
                $session['token'] = $token;
                $this->keep($user, $session, self::SESSION_SECONDS);
            }
            if ($session['limited']) {
                return $this->connectLimited($user, $session);
            }
            $app = $this->app($session['token'], false);
            $this->change([...$this->secret($session['token'], $app), Settings::SENDER => $session['sender'], Settings::LIMITED_APP => '', Settings::WAITING_CONNECTION => '', Settings::OLD_PERMISSION => '']);
            $this->cancel($user);

            return true;
        } finally {
            $lock->release();
        }
    }

    /** @param  array{sender: string, limited: bool, device_code: string, token: string, tries: int}  $session */
    private function connectLimited(int $user, #[\SensitiveParameter] array $session): bool
    {
        $token = $session['token'];
        $app = $this->app($token, true);
        $error = '';
        try {
            $role = $this->allowMailbox($token, $app['principal'], $session['sender']);
        } catch (MailFailed $failed) {
            // A mailbox that is not there is for the user to correct; an app that is not known yet takes some time.
            if ($failed->getCode() === 0) {
                throw $failed;
            }
            if (in_array($failed->getCode(), [400, 404], true) && $session['tries'] < self::EXCHANGE_TRIES) {
                $this->keep($user, [...$session, 'tries' => $session['tries'] + 1], self::SESSION_SECONDS);

                return false;
            }
            $role = null;
            $error = $failed->getMessage();
        }
        // The app that the site mails through already, and that works: it only gets a new secret, and what the connection of before
        // could do more goes. Not sooner: only after days or hours of mailing it is sure that nothing leans on that any more.
        $known = $role !== null && $this->settings->get(Settings::REFUSED) === '' && $this->settings->get(Settings::CLIENT_ID) === $app['client'] && $this->settings->get(Settings::SENDER) === $session['sender'];
        if ($known) {
            $this->removeOldPermissions($token, $app['principal'], $role);
        }
        $new = [...$this->secret($token, $app), Settings::SENDER => $session['sender'], Settings::LIMITED_APP => $app['principal']];
        if ($known) {
            $this->change([...$new, Settings::WAITING_CONNECTION => '', Settings::OLD_PERMISSION => '']);
            $this->cancel($user);

            return true;
        }
        $this->locked(fn () => $this->limited->wait($new, $error));
        $this->cancel($user);

        return true;
    }

    /** For Exchange Online PowerShell, or null when nothing waits for it. */
    public function commands(): ?string
    {
        $new = $this->limited->waiting()['settings'] ?? [];
        $app = $new[Settings::LIMITED_APP] ?? '';
        $client = $new[Settings::CLIENT_ID] ?? '';
        $sender = $new[Settings::SENDER] ?? '';
        // They are pasted in a shell, so nothing gets in that is more than an ID or a plain address.
        if (preg_match(self::GUID, $app) !== 1 || preg_match(self::GUID, $client) !== 1 || preg_match(self::PLAIN_ADDRESS, $sender) !== 1) {
            return null;
        }
        $name = $this->appName(true);
        // Exchange Online takes 64 characters.
        $scope = mb_substr("Mail.Send {$sender}", 0, 64);

        return implode("\n", [
            'Connect-ExchangeOnline',
            'Enable-OrganizationCustomization',
            "New-ServicePrincipal -AppId '{$client}' -ObjectId '{$app}' -DisplayName '{$name}'",
            "New-ManagementScope -Name '{$scope}' -RecipientRestrictionFilter \"PrimarySmtpAddress -eq '{$sender}'\"",
            "New-ManagementRoleAssignment -App '{$app}' -Role 'Application Mail.Send' -CustomResourceScope '{$scope}'",
            "Test-ServicePrincipalAuthorization -Identity '{$app}' -Resource '{$sender}'",
        ]);
    }

    /** The test site has an app of its own, so that connecting it never touches the permission that live mails with. */
    private function appName(bool $limited): string
    {
        $name = self::APP_NAME.($limited ? ' een mailbox' : '');
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);
        if (! is_string($host) || in_array($host, config()->array('site.hosts'), true) || preg_match('/^[a-z0-9.-]+$/iD', $host) !== 1) {
            return $name;
        }

        return "{$name} ({$host})";
    }

    public function cancel(int $user): void
    {
        Cache::forget($this->key($user));
    }

    /** @return string|null Null while Microsoft still waits for the sign-in. */
    private function token(int $user, #[\SensitiveParameter] string $deviceCode): ?string
    {
        $response = $this->send(static fn (): Response => Http::asForm()->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->post(self::LOGIN.'/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
            'client_id' => self::CLIENT,
            'device_code' => $deviceCode,
        ]));
        $token = $this->text($response, 'access_token');
        if ($response->successful() && $token !== '') {
            return $token;
        }
        $error = $this->text($response, 'error');
        if (in_array($error, ['authorization_pending', 'slow_down'], true)) {
            return null;
        }
        $this->cancel($user);
        throw new MailFailed(match ($error) {
            'expired_token' => 'De inlogcode is verlopen. Begin opnieuw.',
            'authorization_declined' => 'De inlog is geweigerd.',
            default => $this->loginProblem($response),
        });
    }

    /**
     * Makes the app in the tenant of the administrator, or uses the one that was made here before.
     *
     * @return array{tenant: string, application: string, client: string, principal: string}
     */
    private function app(#[\SensitiveParameter] string $token, bool $limited): array
    {
        $tenant = $this->id($this->graph($token, 'het opvragen van de organisatie', '/organization?$select=id'), 'value.0.id');

        $graph = $this->graph($token, 'het opvragen van Microsoft Graph', "/servicePrincipals?\$filter=appId eq '".self::GRAPH_APP_ID."'&\$select=id,appRoles");
        $graphId = $this->id($graph, 'value.0.id');
        $role = $graph->collect('value.0.appRoles')->first(static fn (mixed $role): bool => data_get($role, 'value') === 'Mail.Send'
            && in_array('Application', (array) data_get($role, 'allowedMemberTypes'), true));
        $roleId = data_get($role, 'id');
        if (! is_string($roleId)) {
            throw new MailFailed('De machtiging Mail.Send is niet gevonden in deze Microsoft-omgeving.');
        }

        $found = $this->findApp($token, $limited);
        $apps = $found->collect('value');
        $at = 'value.0.';
        if ($apps->isEmpty()) {
            $at = '';
            $found = $this->graph($token, 'het aanmaken van de app', '/applications', [
                'displayName' => $this->appName($limited),
                'signInAudience' => 'AzureADMyOrg',
                'tags' => [self::APP_TAG],
                'requiredResourceAccess' => $limited ? [] : [['resourceAppId' => self::GRAPH_APP_ID, 'resourceAccess' => [['id' => $roleId, 'type' => 'Role']]]],
            ]);
        }
        $application = $this->id($found, "{$at}id");
        $client = $this->id($found, "{$at}appId");

        // Addresses that somebody added by hand stay.
        $callbacks = MicrosoftLogin::callbacks();
        if ($callbacks !== []) {
            $known = array_filter((array) $found->json("{$at}web.redirectUris"), is_string(...));
            $this->graph($token, 'het instellen van het inloggen', "/applications/{$application}", [
                'web' => ['redirectUris' => array_values(array_unique([...$known, ...$callbacks]))],
                // Tells whether an account is a guest.
                'optionalClaims' => ['idToken' => [['name' => 'acct', 'essential' => false]]],
            ], 'PATCH');
        }

        $principals = $this->graph($token, 'het opvragen van de app', "/servicePrincipals?\$filter=appId eq '{$client}'&\$select=id");
        $principal = $principals->collect('value')->isEmpty()
            ? $this->id($this->graph($token, 'het aanmaken van de identiteit van de app', '/servicePrincipals', ['appId' => $client]), 'id')
            : $this->id($principals, 'value.0.id');

        $doing = 'het instellen van de machtiging Mail.Send';
        $assigned = data_get($this->graph($token, $doing, "/servicePrincipals/{$principal}/appRoleAssignments")
            ->collect('value')->first(static fn (mixed $assignment): bool => data_get($assignment, 'appRoleId') === $roleId), 'id');
        if ($limited && is_string($assigned)) {
            // From an earlier time. It would add up to the one in Exchange Online.
            $this->graph($token, $doing, "/servicePrincipals/{$principal}/appRoleAssignments/".rawurlencode($assigned), method: 'DELETE');
        } elseif (! $limited && ! is_string($assigned)) {
            $this->graph($token, $doing, "/servicePrincipals/{$graphId}/appRoleAssignedTo", ['principalId' => $principal, 'resourceId' => $graphId, 'appRoleId' => $roleId]);
        }

        return ['tenant' => $tenant, 'application' => $application, 'client' => $client, 'principal' => $principal];
    }

    private function findApp(#[\SensitiveParameter] string $token, bool $limited): Response
    {
        $name = $this->appName($limited);
        $found = $this->graph($token, 'het zoeken naar de app', "/applications?\$filter=displayName eq '{$name}'&\$select=id,appId,tags,web");
        $apps = $found->collect('value');
        if ($apps->count() > 1 || ($apps->count() === 1 && ! in_array(self::APP_TAG, (array) $found->json('value.0.tags'), true))) {
            throw new MailFailed("In deze Microsoft-omgeving staat al een app met de naam \"{$name}\" die niet door deze website is gemaakt. Hernoem of verwijder die in Entra ID en probeer het opnieuw.");
        }

        return $found;
    }

    /**
     * Gives the app the role to mail from this mailbox, in Exchange Online.
     *
     * @return array{id: string, role: string, scope: string} What was given
     */
    private function allowMailbox(#[\SensitiveParameter] string $token, string $principal, string $sender): array
    {
        $mailboxes = $this->graph($token, 'het zoeken naar de mailbox', "/users?\$filter=mail eq '".rawurlencode($sender)."'&\$select=id");
        if ($mailboxes->collect('value')->count() !== 1) {
            throw new MailFailed("Er is geen mailbox met {$sender} als hoofdadres. Een groep of een extra adres van een mailbox kan niet.");
        }
        $scope = '/Users/'.$this->id($mailboxes, 'value.0.id');

        $doing = 'het beperken tot één mailbox in Exchange Online';
        $role = data_get($this->graph($token, $doing, "/beta/roleManagement/exchange/roleDefinitions?\$filter=allowedPrincipalTypes eq 'servicePrincipal'")
            ->collect('value')->first(static fn (mixed $role): bool => data_get($role, 'displayName') === 'Application Mail.Send'), 'id');
        if (! is_string($role) || preg_match(self::GUID, $role) !== 1) {
            throw new MailFailed('Exchange Online kent de rol Application Mail.Send niet.', 501);
        }
        $given = $this->roles($token, $principal)->first(static fn (mixed $given): bool => data_get($given, 'roleDefinitionId') === $role
            && strcasecmp(self::string($given, 'directoryScopeId'), $scope) === 0);

        $id = self::string($given ?? $this->graph($token, $doing, '/beta/roleManagement/exchange/roleAssignments', [
            'principalId' => "/ServicePrincipals/{$principal}", 'roleDefinitionId' => $role, 'directoryScopeId' => $scope, 'appScopeId' => null,
        ])->json(), 'id');

        return ['id' => $id, 'role' => $role, 'scope' => $scope];
    }

    /** @return Collection<array-key, mixed> What the app may do in Exchange Online */
    private function roles(#[\SensitiveParameter] string $token, string $principal): Collection
    {
        return $this->graph($token, 'het opvragen van de rollen in Exchange Online', "/beta/roleManagement/exchange/roleAssignments?\$filter=principalId eq '/ServicePrincipals/{$principal}'")->collect('value')
            // Checked here too: some of these are deleted, and never one of another app.
            ->filter(static fn (mixed $role): bool => strcasecmp(self::string($role, 'principalId'), "/ServicePrincipals/{$principal}") === 0);
    }

    /** @param  array{id: string, role: string, scope: string}  $keep  The role that stays */
    private function removeOldPermissions(#[\SensitiveParameter] string $token, string $principal, array $keep): void
    {
        $doing = 'het weghalen van de oude machtiging';
        foreach ($this->roles($token, $principal) as $role) {
            $id = self::string($role, 'id');
            if ($id !== '' && $id !== $keep['id'] && self::string($role, 'roleDefinitionId') === $keep['role']
                && strcasecmp(self::string($role, 'directoryScopeId'), $keep['scope']) !== 0) {
                $this->graph($token, $doing, '/beta/roleManagement/exchange/roleAssignments/'.rawurlencode($id), method: 'DELETE');
            }
        }

        $old = $this->findApp($token, false);
        if ($old->collect('value')->isEmpty()) {
            return;
        }
        $found = $this->graph($token, $doing, "/servicePrincipals?\$filter=appId eq '".$this->id($old, 'value.0.appId')."'&\$select=id");
        if ($found->collect('value')->isEmpty()) {
            return;
        }
        $path = '/servicePrincipals/'.$this->id($found, 'value.0.id').'/appRoleAssignments';
        // Mail.Send is the only thing this website ever asks for.
        foreach ($this->graph($token, $doing, $path)->collect('value') as $assignment) {
            $this->graph($token, $doing, "{$path}/".rawurlencode(self::string($assignment, 'id')), method: 'DELETE');
        }
    }

    /**
     * A new secret. The others stay, as a copy of the site can use them.
     *
     * @param  array{tenant: string, application: string, client: string, principal: string}  $app
     * @return array<string, string> Settings
     */
    private function secret(#[\SensitiveParameter] string $token, array $app): array
    {
        $until = now()->addMonths(self::SECRET_MONTHS);
        $secret = $this->text($this->graph($token, 'het aanmaken van het clientgeheim', "/applications/{$app['application']}/addPassword", [
            'passwordCredential' => ['displayName' => 'Website '.now()->toDateString(), 'endDateTime' => $until->toIso8601ZuluString()],
        ]), 'secretText');
        if ($secret === '') {
            throw new MailFailed('Microsoft gaf het clientgeheim niet terug.');
        }

        return [
            Settings::TENANT_ID => $app['tenant'],
            Settings::CLIENT_ID => $app['client'],
            Settings::CLIENT_SECRET => $secret,
            Settings::CLIENT_SECRET_UNTIL => $until->toDateString(),
            Settings::LOGIN_CALLBACKS => implode("\n", MicrosoftLogin::callbacks()),
        ];
    }

    /** @param  array<string, string>  $settings */
    private function change(#[\SensitiveParameter] array $settings): void
    {
        $this->locked(fn () => $this->settings->save([...$settings, Settings::REFUSED => '']));
    }

    /** @param  Closure(): void  $change  Not while a test mail is on its way, which changes the connection too */
    private function locked(Closure $change): void
    {
        try {
            Cache::lock(LimitedConnection::LOCK, 120)->block(30, $change);
        } catch (LockTimeoutException) {
            throw new MailFailed('De site is nog bezig met een proefmail. Probeer het over een minuut opnieuw.');
        }
    }

    private static function string(mixed $data, string $key): string
    {
        $value = data_get($data, $key);

        return is_string($value) ? $value : '';
    }

    /**
     * One call as the administrator. The code of the exception is the status of Microsoft.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private function graph(#[\SensitiveParameter] string $token, string $doing, string $path, ?array $payload = null, string $method = 'GET'): Response
    {
        // What was made a second ago is not known everywhere at Microsoft yet: a few tries before it is an error.
        $request = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()
            ->retry(4, 2000, static fn (Throwable $failed): bool => $failed instanceof RequestException && in_array($failed->response->status(), [400, 404], true), throw: false);
        $url = (str_starts_with($path, '/beta/') ? 'https://graph.microsoft.com' : self::GRAPH).$path;
        $response = $this->send(static fn (): Response => $payload === null ? $request->send($method, $url) : $request->send($method === 'GET' ? 'POST' : $method, $url, ['json' => $payload]));
        if ($response->successful()) {
            return $response;
        }
        $message = $this->text($response, 'error.message');
        Log::warning('Microsoft refused a step of the connection.', ['step' => $doing, 'status' => $response->status(), 'message' => mb_substr($message, 0, 300)]);
        // A tenant where nobody changed Exchange Online before; Microsoft Graph cannot switch that on. Code 0: trying again does not help.
        if (preg_match('/Enable-OrganizationCustomization|dehydrated|currently allowed in your organization/i', $message) === 1) {
            throw new MailFailed('Exchange Online staat nog in de standaardstand en laat daarom geen recht voor één mailbox toe. Voer één keer het commando Enable-OrganizationCustomization uit in Exchange Online PowerShell en koppel daarna opnieuw. Er is niets veranderd aan de huidige koppeling.');
        }
        $code = $this->text($response, 'error.code');
        $code = preg_match('/^\w{1,60}$/', $code) === 1 ? " ({$code})" : '';
        throw new MailFailed(in_array($response->status(), [401, 403], true)
            ? "Microsoft weigerde {$doing}{$code}. Log in met een account met de rol Globale beheerder."
            : "Microsoft gaf een fout bij {$doing}: {$response->status()}{$code}. Probeer het opnieuw.", $response->status());
    }

    private function loginProblem(Response $response): string
    {
        $code = preg_match('/AADSTS(\d{4,7})/', $this->text($response, 'error_description'), $match) === 1 ? $match[1] : '';

        return match ($code) {
            '65001', '90094', '90095' => 'Er is toestemming van een beheerder nodig. Log in met een account met de rol Globale beheerder en geef toestemming',
            '50105' => 'Dit account mag de inlog-app van Microsoft niet gebruiken',
            '53003', '530033' => 'Voorwaardelijke toegang (Conditional Access) blokkeert deze inlog met een code',
            '50076', '50079' => 'Microsoft vraagt meervoudige verificatie (MFA). Rond die af en probeer het opnieuw',
            default => 'Microsoft weigerde de inlog',
        }.($code === '' ? '.' : " (AADSTS{$code}).");
    }

    /** @param  callable(): Response  $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new MailFailed('Microsoft is niet bereikbaar vanaf de server.');
        }
    }

    private function text(Response $response, string $key): string
    {
        $value = $response->json($key);

        return is_string($value) ? $value : '';
    }

    /** An ID from an answer; it goes into the address of a next call. */
    private function id(Response $response, string $key): string
    {
        $id = $this->text($response, $key);

        return preg_match(self::GUID, $id) === 1 ? $id : throw new MailFailed('Microsoft gaf een onverwacht antwoord. Probeer het opnieuw.');
    }

    /** @return array{sender: string, limited: bool, device_code: string, token: string, tries: int}|null */
    private function session(int $user): ?array
    {
        $kept = Cache::get($this->key($user));
        try {
            $session = is_string($kept) ? json_decode(Crypt::decryptString($kept), true) : null;
        } catch (DecryptException) {
            return null;
        }
        $sender = data_get($session, 'sender');
        $deviceCode = data_get($session, 'device_code');
        $token = data_get($session, 'token');
        $tries = data_get($session, 'tries');

        return is_string($sender) && is_string($deviceCode) && is_string($token) ? ['sender' => $sender, 'limited' => data_get($session, 'limited') === true, 'device_code' => $deviceCode, 'token' => $token, 'tries' => is_int($tries) ? $tries : 0] : null;
    }

    /** @param  array{sender: string, limited: bool, device_code: string, token: string, tries: int}  $session */
    private function keep(int $user, array $session, int $seconds): void
    {
        Cache::put($this->key($user), Crypt::encryptString(json_encode($session, JSON_THROW_ON_ERROR)), $seconds);
    }

    private function key(int $user): string
    {
        return "graph-setup:{$user}";
    }
}
