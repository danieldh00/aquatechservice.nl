<?php

namespace Tests\Feature\Mail;

use App\Domains\Cms\User;
use App\Domains\Mail\GraphSetup;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class GraphSetupTest extends TestCase
{
    use RefreshDatabase;

    private const string PATH = '/instellingen/microsoft';

    private const string TENANT = '0193a1c2-7d4e-7f00-8a00-000000000001';

    private const string GRAPH = '0193a1c2-7d4e-7f00-8a00-000000000002';

    private const string ROLE = '0193a1c2-7d4e-7f00-8a00-000000000003';

    private const string APP = '0193a1c2-7d4e-7f00-8a00-000000000004';

    private const string CLIENT = '0193a1c2-7d4e-7f00-8a00-000000000005';

    private const string PRINCIPAL = '0193a1c2-7d4e-7f00-8a00-000000000006';

    private const string LIMITED_APP = '0193a1c2-7d4e-7f00-8a00-000000000007';

    private const string LIMITED_CLIENT = '0193a1c2-7d4e-7f00-8a00-000000000008';

    private const string LIMITED_PRINCIPAL = '0193a1c2-7d4e-7f00-8a00-000000000009';

    private const string MAILBOX = '0193a1c2-7d4e-7f00-8a00-000000000010';

    private const string EXCHANGE_ROLE = '0193a1c2-7d4e-7f00-8a00-000000000011';

    /** What Microsoft answers to a mail through the app for one mailbox. */
    private int $mailStatus = 403;

    /** What Microsoft answers when that app gets its role. */
    private int $assignStatus = 201;

    private string $assignMessage = '';

    /** Whether the app for one mailbox was made. */
    private bool $made = false;

    /** @var list<array<string, string>> The roles in Exchange Online that were given. */
    private array $given = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->travelTo('2026-12-29 12:00:00');
    }

    public function test_only_a_user_of_the_cms_can_connect(): void
    {
        $this->post(self::PATH)->assertRedirect('/login');
        $this->post(self::PATH.'/afronden')->assertRedirect('/login');
        $this->actingAs($this->user('een'))->postJson(self::PATH, ['sender' => "in\$(x)'fo@example.com"])->assertJsonValidationErrors(['sender', 'reach']);
    }

    public function test_one_sign_in_makes_and_saves_the_connection(): void
    {
        $this->microsoft();
        $this->actingAs($this->user('een'));
        $this->start()->assertExactJson(['login' => ['code' => 'ABCD-EFGH', 'url' => 'https://microsoft.com/devicelogin', 'seconds' => 900, 'interval' => 5]]);
        $done = $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertStringNotContainsString('nieuw-geheim', (string) $done->getContent());

        $settings = app(Settings::class);
        $this->assertSame([self::TENANT, self::CLIENT, 'nieuw-geheim', 'info@example.com'], array_map($settings->get(...), [Settings::TENANT_ID, Settings::CLIENT_ID, Settings::CLIENT_SECRET, Settings::SENDER]));
        $this->assertStringNotContainsString('nieuw-geheim', Setting::query()->findOrFail(Settings::CLIENT_SECRET)->value);
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->component('MicrosoftPage', false)
            ->where('canTest', true)->where('connection.waiting', null)->where('connection.until', '29-12-2028')->where('connection.endsSoon', false));
        $this->travelTo('2028-12-10');
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.endsSoon', true));

        Http::assertSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/applications') && $sent['tags'] === [GraphSetup::APP_TAG]
            && data_get($sent->data(), 'requiredResourceAccess.0.resourceAccess') === [['id' => self::ROLE, 'type' => 'Role']]);
        Http::assertSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/appRoleAssignedTo')
            && $sent->data() === ['principalId' => self::PRINCIPAL, 'resourceId' => self::GRAPH, 'appRoleId' => self::ROLE]);

        // The sign-in is gone.
        $this->postJson(self::PATH.'/afronden')->assertJsonPath('error', 'De inlogcode is verlopen. Begin opnieuw.');
    }

    public function test_the_app_of_an_earlier_time_is_used_again(): void
    {
        $this->microsoft(apps: [['id' => self::APP, 'appId' => self::CLIENT, 'tags' => [GraphSetup::APP_TAG]]], principals: [['id' => self::PRINCIPAL]], roles: [['id' => 'eerder', 'appRoleId' => self::ROLE]]);
        $this->actingAs($this->user('een'));
        $this->start();
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $posts = Http::recorded(static fn (Request $sent): bool => $sent->method() === 'POST' && str_starts_with($sent->url(), 'https://graph.microsoft.com'));
        $this->assertCount(1, $posts);
    }

    public function test_the_app_can_be_used_to_sign_in(): void
    {
        config(['app.url' => 'https://test.example.com']);
        $this->microsoft(apps: [['id' => self::APP, 'appId' => self::CLIENT, 'tags' => [GraphSetup::APP_TAG], 'web' => ['redirectUris' => ['https://aquatechservice.nl/login/microsoft/terug']]]], principals: [['id' => self::PRINCIPAL]]);
        $this->actingAs($this->user('een'));
        $this->start();
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        // The test site has an app of its own.
        Http::assertSent(static fn (Request $sent): bool => str_contains(urldecode($sent->url()), "displayName eq 'Website aquatechservice.nl mail (test.example.com)'"));
        // Addresses that were there already stay.
        Http::assertSent(static fn (Request $sent): bool => $sent->method() === 'PATCH' && str_ends_with($sent->url(), '/applications/'.self::APP)
            && data_get($sent->data(), 'web.redirectUris') === ['https://aquatechservice.nl/login/microsoft/terug', 'https://test.example.com/login/microsoft/terug']
            && data_get($sent->data(), 'optionalClaims.idToken.0.name') === 'acct');
        $this->assertSame('https://test.example.com/login/microsoft/terug', app(Settings::class)->get(Settings::LOGIN_CALLBACKS));
    }

    public function test_an_app_for_one_mailbox_takes_over_after_test_mails_in_a_row(): void
    {
        $this->connectedForAll();
        $this->exchange();
        $this->start('sender');
        $done = $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertStringNotContainsString('beperkt-geheim', (string) $done->getContent());

        // An app of its own, with nothing in Entra ID, and only the role for this mailbox.
        Http::assertSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/applications') && $sent['displayName'] === 'Website aquatechservice.nl mail een mailbox' && $sent['requiredResourceAccess'] === []);
        Http::assertNotSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/appRoleAssignedTo'));
        Http::assertSent(static fn (Request $sent): bool => $sent->method() === 'POST' && str_ends_with($sent->url(), '/beta/roleManagement/exchange/roleAssignments')
            && $sent->data() === ['principalId' => '/ServicePrincipals/'.self::LIMITED_PRINCIPAL, 'roleDefinitionId' => self::EXCHANGE_ROLE, 'directoryScopeId' => '/Users/'.self::MAILBOX, 'appScopeId' => null]);

        // The sign-in of the administrator is gone, so asking again makes nothing.
        $this->postJson(self::PATH.'/afronden')->assertJsonStructure(['error']);
        $this->assertCount(1, $this->sent('POST', 'addPassword'));

        // Nothing has changed yet, and the secret does not leave the server.
        $this->assertSame(self::CLIENT, $this->setting(Settings::CLIENT_ID));
        $this->assertStringNotContainsString('beperkt-geheim', Setting::query()->findOrFail(Settings::WAITING_CONNECTION)->value);
        $page = $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('canTest', true)->where('connection.limited', false)
            ->where('connection.waiting.sender', 'info@example.com')->where('connection.waiting.error', ''));
        $this->assertStringNotContainsString('beperkt-geheim', (string) $page->getContent());

        // Exchange Online does not follow yet: the old connection and its permission stay.
        $this->travel(2)->minutes();
        $this->artisan('aanvragen:mailen');
        $this->assertCount(1, $this->sent('POST', '/sendMail'));
        $this->assertSame(self::CLIENT, $this->setting(Settings::CLIENT_ID));
        $this->assertCount(0, $this->sent('DELETE', ''));

        // One server of Exchange Online that knows the role is not enough: the next one refuses again.
        $mails = 1;
        foreach ([202, 202, 202, 403, 202, 202, 202] as $this->mailStatus) {
            $this->travel(31)->minutes();
            $this->artisan('aanvragen:mailen');
            $this->assertCount(++$mails, $this->sent('POST', '/sendMail'));
            $this->assertSame(self::CLIENT, $this->setting(Settings::CLIENT_ID));
        }
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.waiting.good', 3)->where('connection.waiting.needed', 4));
        $this->travel(14)->minutes();
        $this->artisan('aanvragen:mailen');
        $this->assertCount($mails, $this->sent('POST', '/sendMail'));
        $this->travel(1)->minutes();
        $this->artisan('aanvragen:mailen');
        $this->assertSame([self::LIMITED_CLIENT, 'beperkt-geheim', self::LIMITED_PRINCIPAL, '', '1'], array_map($this->setting(...), [Settings::CLIENT_ID, Settings::CLIENT_SECRET, Settings::LIMITED_APP, Settings::WAITING_CONNECTION, Settings::OLD_PERMISSION]));
        // The test mails went through the new app, to the mailbox itself.
        Http::assertSent(static fn (Request $sent): bool => str_contains($sent->url(), self::TENANT.'/oauth2') && $sent['client_id'] === self::LIMITED_CLIENT);
        Http::assertNotSent(static fn (Request $sent): bool => str_contains($sent->url(), self::TENANT.'/oauth2') && $sent['client_id'] === self::CLIENT);
        Http::assertSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail') && data_get($sent->data(), 'message.toRecipients.*.emailAddress.address') === ['info@example.com']);
        // Nothing is taken away while it is new.
        $this->assertCount(0, $this->sent('DELETE', ''));
    }

    public function test_connecting_once_more_takes_the_old_permission_away_only_when_the_new_one_mails(): void
    {
        $this->connectedForAll();
        $this->exchange();
        $this->mailStatus = 202;
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        for ($mail = 1; $mail <= 4; $mail++) {
            $this->travel(16)->minutes();
            $this->artisan('aanvragen:mailen');
        }
        $this->assertSame(self::LIMITED_CLIENT, $this->setting(Settings::CLIENT_ID));
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.oldPermission', true)->where('connection.waiting', null));

        // While Microsoft refuses it: nothing goes, and it waits for a test mail again.
        app(Settings::class)->save([Settings::REFUSED => 'geweigerd']);
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertCount(0, $this->sent('DELETE', ''));
        // Nothing mails now, so the first one is enough.
        $this->travel(2)->minutes();
        $this->artisan('aanvragen:mailen');
        $this->assertSame(['', ''], [$this->setting(Settings::WAITING_CONNECTION), $this->setting(Settings::REFUSED)]);

        // Of the roles only an older one of this app for another mailbox goes.
        $role = $this->given[0];
        $this->given = [
            $role,
            [...$role, 'id' => 'dubbel'],
            [...$role, 'id' => 'oud', 'directoryScopeId' => '/Users/'.self::TENANT],
            [...$role, 'id' => 'lezen', 'roleDefinitionId' => self::APP, 'directoryScopeId' => '/'],
            [...$role, 'id' => 'ander', 'principalId' => '/ServicePrincipals/'.self::GRAPH, 'directoryScopeId' => '/'],
        ];
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertCount(1, $this->sent('DELETE', self::PRINCIPAL.'/appRoleAssignments/eerder'));
        $this->assertCount(1, $this->sent('DELETE', '/exchange/roleAssignments/oud'));
        $this->assertCount(2, $this->sent('DELETE', ''));
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.oldPermission', false)->where('connection.waiting', null)->where('connection.limited', true));
    }

    public function test_a_role_that_is_refused_leaves_the_connection_and_gives_the_commands(): void
    {
        $this->connectedForAll();
        $this->exchange(assign: 403);
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertSame(self::CLIENT, $this->setting(Settings::CLIENT_ID));
        $this->assertCount(0, $this->sent('DELETE', ''));
        $commands = (string) app(GraphSetup::class)->commands();
        $this->assertStringContainsString("-ObjectId '".self::LIMITED_PRINCIPAL."'", $commands);
        $this->assertStringContainsString("\"PrimarySmtpAddress -eq 'info@example.com'\"", $commands);
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.waiting.commands', $commands)
            ->where('connection.waiting.error', static fn (string $error): bool => str_contains($error, 'weigerde het beperken')));

        // Never something else than an address in a command.
        $waiting = json_decode($this->setting(Settings::WAITING_CONNECTION), true);
        data_set($waiting, 'settings.'.Settings::SENDER, "x'; Remove-Item@example.com");
        app(Settings::class)->save([Settings::WAITING_CONNECTION => (string) json_encode($waiting)]);
        $this->assertNull(app(GraphSetup::class)->commands());
    }

    public function test_an_app_that_exchange_does_not_know_yet_is_tried_again_with_the_same_sign_in(): void
    {
        $this->connectedForAll();
        $this->exchange(assign: 404);
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => false]);
        $this->assertCount(0, $this->sent('POST', 'addPassword'));
        $this->assignStatus = 201;
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertCount(1, $this->sent('POST', 'addPassword'));
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.waiting.error', ''));

        // Not without end.
        $this->given = [];
        $this->assignStatus = 404;
        $this->start('sender');
        for ($asked = 1; $this->postJson(self::PATH.'/afronden')->json('done') === false; $asked++) {
            $this->assertLessThan(10, $asked);
        }
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.waiting.error', static fn (string $error): bool => $error !== ''));
    }

    public function test_a_tenant_that_allows_no_roles_yet_is_told_and_changes_nothing(): void
    {
        $this->connectedForAll();
        $this->exchange(assign: 400);
        $this->assignMessage = "The command you tried to run isn't currently allowed in your organization. To run this command, you first need to run the command: Enable-OrganizationCustomization.";
        $this->start('sender');
        $this->assertStringContainsString('Enable-OrganizationCustomization', $this->error());
        $this->assertSame([self::CLIENT, ''], [$this->setting(Settings::CLIENT_ID), $this->setting(Settings::WAITING_CONNECTION)]);
        $this->assertCount(0, $this->sent('POST', 'addPassword'));
        $this->assertCount(0, $this->sent('DELETE', ''));

        // After the command the same sign-in is enough.
        $this->assignStatus = 201;
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        $this->assertNotSame('', $this->setting(Settings::WAITING_CONNECTION));
    }

    public function test_an_address_without_a_mailbox_makes_no_connection(): void
    {
        $this->connectedForAll();
        $this->exchange(mailboxes: []);
        $this->start('sender');
        $this->assertStringContainsString('geen mailbox', $this->error());
        $this->assertSame('', $this->setting(Settings::WAITING_CONNECTION));
        $this->assertCount(0, $this->sent('POST', 'addPassword'));
    }

    public function test_a_connection_that_never_works_gets_few_test_mails_and_then_none(): void
    {
        $this->connectedForAll();
        $this->exchange();
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        for ($minutes = 0; $minutes < 48 * 60; $minutes += 5) {
            $this->travel(5)->minutes();
            $this->artisan('aanvragen:mailen');
        }
        $sent = count($this->sent('POST', '/sendMail'));
        $this->assertGreaterThan(20, $sent);
        $this->assertLessThan(32, $sent);
        $this->assertSame(self::CLIENT, $this->setting(Settings::CLIENT_ID));
        $this->get(self::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.waiting.gaveUp', true)->where('canTest', true));
    }

    public function test_an_app_that_was_not_made_here_is_left_alone(): void
    {
        $this->microsoft(apps: [['id' => self::APP, 'appId' => self::CLIENT, 'tags' => []]]);
        $this->actingAs($this->user('een'));
        $this->start();
        $this->assertStringContainsString('niet door deze website', $this->error());
        Http::assertNotSent(static fn (Request $sent): bool => str_contains($sent->url(), 'addPassword'));
    }

    public function test_waiting_and_only_for_the_user_who_started(): void
    {
        $this->microsoft(token: ['error' => 'authorization_pending']);
        $this->actingAs($this->user('een'));
        $this->start();
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => false]);
        $this->flushSession()->actingAs($this->user('twee'))->postJson(self::PATH.'/afronden')->assertJsonStructure(['error']);
        $this->flushSession()->actingAs(User::query()->where('name', 'een')->sole());
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => false]);
        $this->deleteJson(self::PATH)->assertOk();
        $this->postJson(self::PATH.'/afronden')->assertJsonStructure(['error']);
    }

    public function test_what_microsoft_refuses_is_told(): void
    {
        $this->microsoft(token: ['error' => 'access_denied', 'error_description' => 'AADSTS53003: blocked']);
        $this->actingAs($this->user('een'));
        $this->start();
        $this->assertStringContainsString('AADSTS53003', $this->error());
        $this->assertSame('', app(Settings::class)->get(Settings::CLIENT_ID));
    }

    public function test_a_failed_step_is_told_and_can_be_done_again_with_the_same_sign_in(): void
    {
        $this->microsoft(assign: 403);
        $this->actingAs($this->user('een'));
        $this->start();
        foreach ([1, 2] as $try) {
            $this->assertStringContainsString('Globale beheerder', $this->error(), "Try {$try}");
        }
        $this->assertCount(1, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/token')));
    }

    public function test_only_an_address_of_microsoft_is_shown(): void
    {
        Http::fake(['*' => Http::response(['device_code' => 'x', 'user_code' => 'y', 'verification_uri' => 'https://evilmicrosoft.com/devicelogin'])]);
        $this->actingAs($this->user('een'));
        $this->start()->assertExactJson(['error' => 'Microsoft gaf geen inlogcode.']);
    }

    /** The site mails through the app for every mailbox. */
    private function connectedForAll(): void
    {
        config(['app.url' => 'https://aquatechservice.nl']);
        app(Settings::class)->save([Settings::TENANT_ID => self::TENANT, Settings::CLIENT_ID => self::CLIENT, Settings::CLIENT_SECRET => 'oud-geheim', Settings::SENDER => 'info@example.com']);
        $this->actingAs($this->user('een'));
    }

    private function setting(string $name): string
    {
        app(Settings::class)->reload();

        return app(Settings::class)->get($name);
    }

    /** @return list<mixed> */
    private function sent(string $method, string $end): array
    {
        return array_values(Http::recorded(static fn (Request $sent): bool => $sent->method() === $method && str_ends_with($sent->url(), $end))->all());
    }

    /**
     * Microsoft with the app for every mailbox, for making the one for one mailbox next to it.
     *
     * @param  list<array<string, string>>  $mailboxes
     */
    private function exchange(int $assign = 201, array $mailboxes = [['id' => self::MAILBOX]]): void
    {
        $this->assignStatus = $assign;
        $graph = 'https://graph.microsoft.com/v1.0';
        $exchange = 'https://graph.microsoft.com/beta/roleManagement/exchange';
        Http::fake([
            'https://login.microsoftonline.com/'.self::TENANT.'/*' => Http::response(['access_token' => 'app-token']),
            "{$graph}/users/*/sendMail" => fn () => Http::response(status: $this->mailStatus),
            "{$graph}/users?*" => Http::response(['value' => $mailboxes]),
            "{$graph}/applications?*" => function (Request $request) {
                $limited = str_contains(urldecode($request->url()), 'een mailbox');
                $app = $limited ? ['id' => self::LIMITED_APP, 'appId' => self::LIMITED_CLIENT] : ['id' => self::APP, 'appId' => self::CLIENT];

                return Http::response(['value' => $limited && ! $this->made ? [] : [[...$app, 'tags' => [GraphSetup::APP_TAG]]]]);
            },
            "{$graph}/applications" => function () {
                $this->made = true;

                return Http::response(['id' => self::LIMITED_APP, 'appId' => self::LIMITED_CLIENT], 201);
            },
            "{$graph}/applications/".self::LIMITED_APP.'/addPassword' => Http::response(['secretText' => 'beperkt-geheim']),
            "{$graph}/applications/".self::LIMITED_APP => Http::response(status: 204),
            "{$graph}/servicePrincipals?*".self::LIMITED_CLIENT.'*' => Http::response(['value' => [['id' => self::LIMITED_PRINCIPAL]]]),
            "{$graph}/servicePrincipals/".self::LIMITED_PRINCIPAL.'/appRoleAssignments' => Http::response(['value' => []]),
            "{$exchange}/roleDefinitions?*" => Http::response(['value' => [['id' => self::APP, 'displayName' => 'Application Mail.Read'], ['id' => self::EXCHANGE_ROLE, 'displayName' => 'Application Mail.Send']]]),
            "{$exchange}/roleAssignments?*" => fn () => Http::response(['value' => $this->given]),
            "{$exchange}/roleAssignments/*" => Http::response(status: 204),
            "{$exchange}/roleAssignments" => function () {
                if ($this->assignStatus !== 201) {
                    return Http::response(['error' => ['code' => 'Refused', 'message' => $this->assignMessage]], $this->assignStatus);
                }
                $this->given = [['id' => 'rol', 'principalId' => '/ServicePrincipals/'.self::LIMITED_PRINCIPAL, 'roleDefinitionId' => self::EXCHANGE_ROLE, 'directoryScopeId' => '/Users/'.self::MAILBOX]];

                return Http::response($this->given[0], 201);
            },
        ]);
        $this->microsoft(principals: [['id' => self::PRINCIPAL]], roles: [['id' => 'eerder', 'appRoleId' => self::ROLE]]);
    }

    /** @return TestResponse<Response> */
    private function start(string $reach = 'all'): TestResponse
    {
        return $this->postJson(self::PATH, ['sender' => 'info@example.com', 'reach' => $reach, 'own_password' => 'geheim-wachtwoord'])->assertOk();
    }

    private function error(): string
    {
        $error = $this->postJson(self::PATH.'/afronden')->assertOk()->json('error');
        $this->assertIsString($error);

        return $error;
    }

    private function user(string $name): User
    {
        return User::query()->create(['name' => $name, 'email' => "{$name}@example.com", 'password' => 'geheim-wachtwoord']);
    }

    /**
     * @param  array<string, string>  $token
     * @param  list<array<string, mixed>>  $apps
     * @param  list<array<string, mixed>>  $principals
     * @param  list<array<string, mixed>>  $roles
     */
    private function microsoft(array $token = ['access_token' => 'admin-token'], array $apps = [], array $principals = [], array $roles = [], int $assign = 201): void
    {
        $graph = 'https://graph.microsoft.com/v1.0';
        $login = 'https://login.microsoftonline.com/organizations/oauth2/v2.0';
        Http::fake([
            "{$login}/devicecode" => Http::response(['device_code' => 'device', 'user_code' => 'ABCD-EFGH', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
            "{$login}/token" => Http::response($token, isset($token['error']) ? 400 : 200),
            "{$graph}/organization*" => Http::response(['value' => [['id' => self::TENANT]]]),
            "{$graph}/servicePrincipals?*00000003-0000-0000-c000-000000000000*" => Http::response(['value' => [['id' => self::GRAPH, 'appRoles' => [['id' => self::ROLE, 'value' => 'Mail.Send', 'allowedMemberTypes' => ['Application']]]]]]),
            "{$graph}/servicePrincipals?*".self::CLIENT.'*' => Http::response(['value' => $principals]),
            "{$graph}/servicePrincipals/".self::PRINCIPAL.'/appRoleAssignments' => Http::response(['value' => $roles]),
            "{$graph}/servicePrincipals/".self::PRINCIPAL.'/appRoleAssignments/*' => Http::response(status: 204),
            "{$graph}/servicePrincipals/".self::GRAPH.'/appRoleAssignedTo' => Http::response($assign === 201 ? ['id' => 'x'] : ['error' => ['code' => 'Authorization_RequestDenied']], $assign),
            // Not known everywhere yet at the first try.
            "{$graph}/servicePrincipals" => Http::sequence([Http::response(['error' => ['code' => 'Request_BadRequest']], 400)])->whenEmpty(Http::response(['id' => self::PRINCIPAL], 201)),
            "{$graph}/applications?*" => Http::response(['value' => $apps]),
            "{$graph}/applications/".self::APP.'/addPassword' => Http::response(['secretText' => 'nieuw-geheim']),
            "{$graph}/applications/".self::APP => Http::response(status: 204),
            "{$graph}/applications" => Http::response(['id' => self::APP, 'appId' => self::CLIENT], 201),
        ]);
    }
}
