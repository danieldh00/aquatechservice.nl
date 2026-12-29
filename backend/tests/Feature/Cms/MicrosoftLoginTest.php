<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\MicrosoftLogin;
use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class MicrosoftLoginTest extends TestCase
{
    use RefreshDatabase;

    private const string TENANT = '0193a1c2-7d4e-7f00-8a00-000000000001';

    private const string CLIENT = '0193a1c2-7d4e-7f00-8a00-000000000005';

    private const string ACCOUNT = '0193a1c2-7d4e-7f00-8a00-000000000009';

    private const string SITE = 'https://aquatechservice.nl';

    /** What Microsoft got at the start of the last sign-in, and what it answers. */
    private string $challenge = '';

    private string $token = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withMiddleware(RequireMfa::class);
        Http::fake(function (Request $sent) {
            $verifier = $sent['code_verifier'];
            $this->assertSame($this->challenge, $this->base64(hash('sha256', is_string($verifier) ? $verifier : '', true)));

            return Http::response(['id_token' => $this->token]);
        });
        $this->freezeTime();
        config(['app.url' => self::SITE]);
        app(Settings::class)->save([
            Settings::TENANT_ID => self::TENANT, Settings::CLIENT_ID => self::CLIENT, Settings::CLIENT_SECRET => 'geheim',
            Settings::LOGIN_CALLBACKS => implode("\n", MicrosoftLogin::callbacks()),
        ]);
    }

    public function test_without_the_connection_there_is_no_button(): void
    {
        $this->get(self::SITE.'/login')->assertInertia(static fn (AssertableInertia $page) => $page->where('microsoft', true));
        $this->get('https://www.aquatechservice.nl/login')->assertInertia(static fn (AssertableInertia $page) => $page->where('microsoft', true));
        $this->get('https://example.com/login')->assertInertia(static fn (AssertableInertia $page) => $page->where('microsoft', false));
        app(Settings::class)->save([Settings::LOGIN_CALLBACKS => '']);
        $this->get(self::SITE.'/login')->assertInertia(static fn (AssertableInertia $page) => $page->where('microsoft', false));
        $this->get(self::SITE.'/login/microsoft')->assertRedirect(self::SITE.'/login');
        $this->actingAs($this->user())->post(self::SITE.'/profiel/microsoft')->assertForbidden();
    }

    public function test_linking_and_then_signing_in(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $this->post(self::SITE.'/profiel/microsoft', ['current_password' => 'geheim-wachtwoord'])->assertSessionHasErrors('code');
        $to = $this->post(self::SITE.'/profiel/microsoft', ['current_password' => 'geheim-wachtwoord', 'code' => $this->code($user)])
            ->assertSessionHasNoErrors()->headers->get('Location');
        $this->back((string) $to)->assertRedirect(self::SITE.'/profiel')->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame([self::TENANT, self::ACCOUNT, 'daniel@example.com'], [$user->microsoft_tenant_id, $user->microsoft_id, $user->microsoft_name]);
        Http::assertSent(static fn (Request $sent): bool => $sent->url() === 'https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/token'
            && $sent['client_secret'] === 'geheim' && $sent['redirect_uri'] === self::SITE.'/login/microsoft/terug');

        $this->post(self::SITE.'/logout');
        // The name at Microsoft may change.
        $this->signIn(['preferred_username' => 'anders@example.com'])->assertRedirect(self::SITE.'/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->delete(self::SITE.'/profiel/microsoft')->assertRedirect(self::SITE.'/profiel');
        $this->post(self::SITE.'/logout');
        $this->signIn()->assertSessionHasErrors('session');
        $this->assertGuest();
    }

    public function test_without_mfa_at_microsoft_the_site_asks_for_its_own_code(): void
    {
        $user = $this->linked();
        $this->signIn(['amr' => ['pwd']])->assertRedirect(self::SITE.'/login/code');
        $this->assertGuest();
        $this->get(self::SITE.'/login/code')->assertInertia(static fn (AssertableInertia $page) => $page->where('step', 'code')->where('microsoft', true));
        $this->post(self::SITE.'/login/code', ['code' => $this->code($user)])->assertRedirect(self::SITE.'/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_account_that_is_not_linked_gets_nowhere(): void
    {
        // Also not with the e-mail address of a user.
        $this->user();
        $this->signIn(['preferred_username' => 'beheer@example.com', 'email' => 'beheer@example.com'])
            ->assertRedirect(self::SITE.'/login')->assertSessionHasErrors('session');
        $this->assertGuest();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function wrongClaims(): array
    {
        return [
            'another app' => [['aud' => self::TENANT]],
            'another tenant' => [['tid' => self::CLIENT]],
            'another issuer' => [['iss' => 'https://login.microsoftonline.com/'.self::CLIENT.'/v2.0']],
            'another sign-in' => [['nonce' => 'x']],
            'expired' => [['exp' => 1]],
            'no account' => [['oid' => null]],
        ];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('wrongClaims')]
    public function test_a_token_that_is_not_for_this_sign_in_is_refused(array $claims): void
    {
        $this->linked();
        $this->signIn($claims)->assertRedirect(self::SITE.'/login')->assertSessionHasErrors(['session' => 'Microsoft gaf een onverwacht antwoord. Probeer het opnieuw.']);
        $this->assertGuest();
    }

    public function test_the_answer_counts_once_and_only_in_the_browser_that_asked(): void
    {
        $this->linked();
        $this->get(self::SITE.'/login/microsoft/terug?state[]=a&code[]=b&error[]=c')->assertRedirect(self::SITE.'/login')->assertSessionHasErrors('session');
        $this->get(self::SITE.'/login/microsoft/terug?code=x&state=y')->assertRedirect(self::SITE.'/login')->assertSessionHasErrors('session');
        $to = $this->startUrl();
        $this->get(self::SITE.'/login/microsoft/terug?code=x&state=anders')->assertSessionHasErrors('session');
        $this->back($to)->assertSessionHasErrors('session');
        $this->get(self::SITE.'/login/microsoft/terug?error=access_denied&state='.$this->queryOf($this->startUrl())['state'])
            ->assertSessionHasErrors(['session' => 'Het inloggen bij Microsoft is afgebroken of geweigerd.']);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_one_account_belongs_to_one_user(): void
    {
        $this->linked();
        $other = $this->user('ander@example.com');
        $this->actingAs($other);
        $to = $this->post(self::SITE.'/profiel/microsoft', ['current_password' => 'geheim-wachtwoord', 'code' => $this->code($other)])->headers->get('Location');
        $this->back((string) $to)->assertSessionHasErrors(['session' => 'Dit Microsoft-account is al gekoppeld aan een andere gebruiker.']);
        $this->assertNull($other->refresh()->microsoft_id);
    }

    public function test_an_archived_user_loses_the_link(): void
    {
        $user = $this->linked();
        $user->delete();
        $user->restore();
        $this->signIn()->assertSessionHasErrors('session');
        $this->assertGuest();
    }

    private function startUrl(): string
    {
        return (string) $this->get(self::SITE.'/login/microsoft')->headers->get('Location');
    }

    /**
     * @param  array<string, mixed>  $claims
     * @return TestResponse<Response>
     */
    private function signIn(array $claims = []): TestResponse
    {
        return $this->back($this->startUrl(), $claims);
    }

    /**
     * Comes back from Microsoft, which checks the code verifier and puts the claims in the token.
     *
     * @param  array<string, mixed>  $claims
     * @return TestResponse<Response>
     */
    private function back(string $to, array $claims = []): TestResponse
    {
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/authorize?', $to);
        $query = $this->queryOf($to);
        $token = [
            'aud' => self::CLIENT, 'tid' => self::TENANT, 'iss' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0', 'oid' => self::ACCOUNT,
            'nonce' => $query['nonce'], 'exp' => now()->getTimestamp() + 3600, 'preferred_username' => 'daniel@example.com', 'amr' => ['pwd', 'mfa'], ...$claims,
        ];
        $this->challenge = $query['code_challenge'];
        $this->token = 'kop.'.$this->base64((string) json_encode($token)).'.handtekening';

        return $this->get(self::SITE.'/login/microsoft/terug?code=eenmalig&state='.$query['state']);
    }

    /** @return array{state: string, nonce: string, code_challenge: string} */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $text = static fn (string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';

        return ['state' => $text('state'), 'nonce' => $text('nonce'), 'code_challenge' => $text('code_challenge')];
    }

    private function base64(string $text): string
    {
        return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    }

    private function code(User $user): string
    {
        return (new Google2FA)->oathTotp((string) $user->mfa_secret, intdiv(now()->getTimestamp(), 30));
    }

    /** Signed in, with the code when the user has MFA. */
    #[\Override]
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        Auth::login($user);

        return $this;
    }

    private function user(string $email = 'beheer@example.com'): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => $email, 'password' => 'geheim-wachtwoord', 'mfa_secret' => (new Google2FA)->generateSecretKey(32)]);
    }

    private function linked(): User
    {
        $user = $this->user();
        $user->update(['microsoft_tenant_id' => self::TENANT, 'microsoft_id' => self::ACCOUNT, 'microsoft_name' => 'daniel@example.com']);

        return $user;
    }
}
