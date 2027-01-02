<?php

namespace Tests\Feature\Abuse;

use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Settings\Settings;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Somebody at a browser that was left open. What does lasting harm takes the password and a code there (OwnerCheck). A new action
 * of that kind belongs in `actions`.
 */
final class OpenSessionTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'geheim-wachtwoord';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->withMiddleware(RequireMfa::class);
        Http::preventStrayRequests();
        Http::fake([
            'login.microsoftonline.com/*/devicecode' => Http::response(['device_code' => 'geheim', 'user_code' => 'ABCD', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'graph.microsoft.com/*' => Http::response(null, 202),
            'hub.example.com/*' => Http::response([], 422),
        ]);
        app(Settings::class)->save([
            Settings::RECIPIENTS => 'bedrijf@example.com', Settings::SENDER => 'info@example.com',
            Settings::TENANT_ID => 'tenant', Settings::CLIENT_ID => 'client', Settings::CLIENT_SECRET => 'secret',
        ]);
        ContactRequest::query()->create(['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo'])->delete();
        $this->user = User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => self::PASSWORD]);
        $this->user->update(['mfa_secret' => (new Google2FA)->generateSecretKey(32), 'mfa_recovery_codes' => ['abcde-23456']]);
        $this->post('/login', ['email' => $this->user->email, 'password' => self::PASSWORD]);
        $this->post('/login/code', ['code' => 'abcde-23456'])->assertRedirect('/dashboard');
    }

    /** @return array<string, array{string, Closure(): array<string, mixed>, Closure(): bool}> The address, what to send, and whether it happened. */
    public static function actions(): array
    {
        return [
            'the requests go to somebody else' => [
                '/instellingen',
                static fn (): array => [Settings::RECIPIENTS => 'ander@example.com'],
                static fn (): bool => app(Settings::class)->recipients() === ['ander@example.com'],
            ],
            'the requests go to somebody else too' => [
                '/instellingen',
                static fn (): array => [Settings::RECIPIENTS => "bedrijf@example.com\nander@example.com"],
                static fn (): bool => app(Settings::class)->recipients() === ['bedrijf@example.com', 'ander@example.com'],
            ],
            'all mail goes through another Microsoft 365' => [
                '/instellingen/microsoft',
                static fn (): array => ['sender' => 'ander@example.com', 'reach' => 'all'],
                static fn (): bool => Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/devicecode'))->isNotEmpty(),
            ],
            'the requests go to another Hub too' => [
                '/instellingen/hub',
                static fn (): array => [Settings::HUB_ADDRESS => 'https://hub.example.com/api/site-inquiries/aquatechservice', Settings::HUB_TOKEN => str_repeat('a', 64)],
                static fn (): bool => app(Settings::class)->get(Settings::HUB_ADDRESS) !== '',
            ],
            'a request is deleted for good' => [
                '/archief/verwijderen',
                static fn (): array => ['items' => ['inzending:'.ContactRequest::query()->withTrashed()->firstOrFail()->id]],
                static fn (): bool => ContactRequest::query()->withTrashed()->doesntExist(),
            ],
        ];
    }

    /**
     * @param  Closure(): array<string, mixed>  $data
     * @param  Closure(): bool  $isDone
     */
    #[DataProvider('actions')]
    public function test_an_open_session_is_not_enough(string $address, Closure $data, Closure $isDone): void
    {
        $data = $data();
        $code = $this->code();
        foreach ([
            'own_password' => [[], ['own_password' => ''], ['own_password' => 'fout', 'code' => $code], ['own_password' => ['x'], 'code' => $code]],
            'code' => [['own_password' => self::PASSWORD], ['own_password' => self::PASSWORD, 'code' => '000000'], ['own_password' => self::PASSWORD, 'code' => ['x']]],
        ] as $field => $tries) {
            foreach ($tries as $try) {
                $this->send($address, [...$data, ...$try])->assertJsonValidationErrors([$field]);
                $this->assertFalse($isDone());
            }
        }
        $this->assertSame([], $this->mailed());

        $this->assertLessThan(400, $this->send($address, [...$data, 'own_password' => self::PASSWORD, 'code' => $code])->status());
        $this->assertTrue($isDone());
        // Whoever looked at that code cannot use it again.
        $this->send('/archief/verwijderen', ['items' => ['x'], 'own_password' => self::PASSWORD, 'code' => $code])->assertJsonValidationErrors(['code']);
    }

    /**
     * @param  Closure(): array<string, mixed>  $data
     * @param  Closure(): bool  $isDone
     */
    #[DataProvider('actions')]
    public function test_the_password_cannot_be_guessed_there(string $address, Closure $data, Closure $isDone): void
    {
        $data = $data();
        for ($i = 0; $i < 5; $i++) {
            $this->send($address, [...$data, 'own_password' => "gok{$i}", 'code' => '000000'])->assertJsonValidationErrors(['own_password']);
        }
        $right = ['own_password' => self::PASSWORD, 'code' => $this->code()];
        $this->send($address, [...$data, ...$right])->assertJsonValidationErrors(['own_password' => 'Te veel pogingen.']);
        $this->assertFalse($isDone());
    }

    public function test_who_got_the_requests_hears_that_they_go_elsewhere(): void
    {
        $change = fn (string $recipients): TestResponse => $this->send('/instellingen', [Settings::RECIPIENTS => $recipients, 'own_password' => self::PASSWORD, 'code' => $this->code()]);
        $this->assertLessThan(400, $change('ander@example.com')->status());
        $this->assertSame([['bedrijf@example.com']], $this->mailed());

        // Another order or way to write it is no change: nothing to ask, and no mail.
        $this->assertLessThan(400, $this->send('/instellingen', [Settings::RECIPIENTS => ' ander@example.com; '])->status());
        $this->assertCount(1, $this->mailed());
        // Another mistake on the screen does not use up the code.
        $this->travel(30)->seconds();
        $change('geen-adres')->assertJsonValidationErrors([Settings::RECIPIENTS]);
        $this->assertLessThan(400, $change('weer@example.com')->status());
        $this->assertSame(['ander@example.com'], $this->mailed()[1]);
    }

    public function test_who_gets_the_requests_hears_that_the_hub_is_turned_off(): void
    {
        app(Settings::class)->save([Settings::HUB_ADDRESS => 'https://hub.example.com/api/site-inquiries/aquatechservice', Settings::HUB_TOKEN => str_repeat('a', 64)]);
        $this->delete('/instellingen/hub')->assertRedirect();
        $this->delete('/instellingen/hub')->assertRedirect();
        $this->assertSame([['bedrijf@example.com']], $this->mailed());
    }

    public function test_who_gets_the_requests_hears_about_another_connection_at_most_once_an_hour(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->send('/instellingen/microsoft', ['sender' => 'ander@example.com', 'reach' => 'all', 'own_password' => self::PASSWORD, 'code' => $this->code()])->assertOk();
            $this->travel(30)->seconds();
        }
        $this->assertSame([['bedrijf@example.com']], $this->mailed());
        $this->travel(1)->hours();
        $this->send('/instellingen/microsoft', ['sender' => 'ander@example.com', 'reach' => 'all', 'own_password' => self::PASSWORD, 'code' => $this->code()])->assertOk();
        $this->assertCount(2, $this->mailed());
    }

    /** Saving a form after that stays on the screen, with what was typed; the login page would take its place. */
    public function test_a_session_that_ended_is_told(): void
    {
        $this->get('/sessie')->assertNoContent();
        $this->post('/logout');
        $this->getJson('/sessie')->assertUnauthorized();
        $this->post('/review/store', ['name' => 'Voorbeeld'], ['X-Inertia' => 'true'])->assertUnauthorized()->assertJson(['message' => 'Je bent uitgelogd.']);
        $this->post('/review/store', ['name' => 'Voorbeeld'])->assertRedirect('/login');
        $this->get('/archief', ['X-Inertia' => 'true'])->assertRedirect('/login');
        $this->post('/logout', [], ['X-Inertia' => 'true'])->assertRedirect();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function send(string $address, array $data): TestResponse
    {
        return $this->postJson($address, $data);
    }

    /** @return list<list<string>> The receivers of each mail. */
    private function mailed(): array
    {
        $mails = Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail'));

        return array_values($mails->map(static fn (array $pair): array => array_values(array_filter(
            (array) data_get($pair[0]->data(), 'message.toRecipients.*.emailAddress.address'), is_string(...),
        )))->all());
    }

    private function code(): string
    {
        return (new Google2FA)->oathTotp((string) $this->user->refresh()->mfa_secret, intdiv(now()->getTimestamp(), 30));
    }
}
