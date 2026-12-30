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
            ->where('canTest', true)->where('connection.commands', null)->where('connection.until', '29-12-2028')->where('connection.endsSoon', false));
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

    public function test_an_app_for_one_mailbox_gets_nothing_in_entra(): void
    {
        $this->microsoft(apps: [['id' => self::APP, 'appId' => self::CLIENT, 'tags' => [GraphSetup::APP_TAG]]], principals: [['id' => self::PRINCIPAL]], roles: [['id' => 'eerder', 'appRoleId' => self::ROLE]]);
        $this->actingAs($this->user('een'));
        $this->start('sender');
        $this->postJson(self::PATH.'/afronden')->assertExactJson(['done' => true]);
        Http::assertNotSent(static fn (Request $sent): bool => str_ends_with($sent->url(), '/appRoleAssignedTo'));
        Http::assertSent(static fn (Request $sent): bool => $sent->method() === 'DELETE' && str_ends_with($sent->url(), self::PRINCIPAL.'/appRoleAssignments/eerder'));
        $commands = (string) app(GraphSetup::class)->commands();
        $this->assertStringContainsString("-ObjectId '".self::PRINCIPAL."'", $commands);
        $this->assertStringContainsString("\"PrimarySmtpAddress -eq 'info@example.com'\"", $commands);

        // Never something else than an address in a command.
        app(Settings::class)->save([Settings::SENDER => "x'; Remove-Item@example.com"]);
        $this->assertNull(app(GraphSetup::class)->commands());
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

    /** @return TestResponse<Response> */
    private function start(string $reach = 'all'): TestResponse
    {
        return $this->postJson(self::PATH, ['sender' => 'info@example.com', 'reach' => $reach])->assertOk();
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
