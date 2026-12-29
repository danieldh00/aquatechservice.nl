<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class MfaTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'geheim-wachtwoord';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withMiddleware(RequireMfa::class);
        $this->freezeTime();
    }

    public function test_without_mfa_a_user_can_sign_in_but_must_set_it_up_first(): void
    {
        $user = $this->user();
        $this->login()->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        foreach (['/dashboard', '/gebruikers', '/updates', '/instellingen'] as $path) {
            $this->get($path)->assertRedirect('/profiel');
        }
        $this->post('/sitemap/generate')->assertRedirect('/profiel');
        $this->get('/profiel')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('mfa', ['enabled' => false, 'recoveryLeft' => 0, 'setup' => null, 'codes' => null]));

        $this->post('/profiel/mfa', ['current_password' => 'fout'])->assertSessionHasErrors('current_password');
        $this->post('/profiel/mfa', ['current_password' => self::PASSWORD])->assertRedirect('/profiel');
        $secret = $this->setupKey();
        $this->post('/profiel/mfa/bevestigen', ['code' => 'geen'])->assertSessionHasErrors('code');
        $this->assertFalse($user->refresh()->hasMfa());

        $token = $user->getRememberToken();
        $this->post('/profiel/mfa/bevestigen', ['code' => $this->code($secret)])->assertSessionHasNoErrors()->assertRedirect('/profiel');
        $user->refresh();
        $this->assertSame($secret, $user->mfa_secret);
        $this->assertNotSame($token, $user->getRememberToken());
        $this->assertStringNotContainsString($secret, (string) json_encode(DB::table('users')->first()));

        // The recovery codes are on the first screen after it, and never again.
        $this->get('/profiel')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('mfa.enabled', true)->where('mfa.setup', null)->where('mfa.codes', $user->mfa_recovery_codes)->has('mfa.codes', 8));
        $this->get('/profiel')->assertInertia(static fn (AssertableInertia $page) => $page->where('mfa.codes', null)->where('mfa.recoveryLeft', 8));
        $this->get('/dashboard')->assertOk();
    }

    public function test_signing_in_takes_the_code_too(): void
    {
        $user = $this->withMfa();
        $this->get('/login/code')->assertRedirect('/login');
        $this->login()->assertRedirect('/login/code');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login/code')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('step', 'code'));

        $this->post('/login/code', ['code' => 'abcdef'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $code = $this->code((string) $user->mfa_secret);
        $this->post('/login/code', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        // The same code does not work twice, the next one does.
        $this->post('/logout');
        $this->login();
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->travel(30)->seconds();
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_staying_signed_in_only_counts_after_the_code(): void
    {
        $user = $this->withMfa();
        $cookie = Auth::guard('web')->getRecallerName();
        $this->login(['remember' => true])->assertCookieMissing($cookie);
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->assertCookie($cookie);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->withMfa();
        $this->login();
        $this->post('/login/code', ['code' => 'ABCDE 23456'])->assertRedirect('/dashboard');
        $this->assertSame(['fghjk-34567'], $user->refresh()->mfa_recovery_codes);
        $this->post('/logout');
        $this->login();
        $this->post('/login/code', ['code' => 'abcde-23456'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_cannot_be_guessed(): void
    {
        $user = $this->withMfa();
        for ($i = 0; $i < 5; $i++) {
            // Giving the password again does not give new tries.
            $this->login();
            $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors(['code' => 'Deze code klopt niet of is al gebruikt.']);
        }
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])
            ->assertSessionHasErrors(['code' => 'Te veel pogingen. Probeer het over 5 minuten opnieuw.']);
        $this->assertGuest();
        $this->travel(301)->seconds();
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->assertRedirect('/dashboard');
    }

    public function test_the_code_step_ends_after_ten_minutes_or_with_another_password(): void
    {
        $user = $this->withMfa();
        $this->login();
        $this->travel(601)->seconds();
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->assertRedirect('/login');
        $this->login();
        $user->refresh()->update(['password' => 'een-ander-wachtwoord']);
        $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_changing_mfa_takes_the_password_and_a_code(): void
    {
        $user = $this->withMfa();
        $this->actingAs($user);
        $old = (string) $user->mfa_secret;
        foreach (['/profiel/mfa', '/profiel/mfa/codes'] as $path) {
            $this->post($path, ['current_password' => self::PASSWORD])->assertSessionHasErrors('code');
            $this->post($path, ['current_password' => 'fout', 'code' => $this->code($old)])->assertSessionHasErrors('current_password');
        }
        $this->post('/profiel/mfa/codes', ['current_password' => self::PASSWORD, 'code' => $this->code($old)])->assertSessionHasNoErrors();
        $this->assertCount(8, $user->refresh()->mfa_recovery_codes ?? []);

        // The old phone works until the new one is confirmed.
        $this->travel(30)->seconds();
        $this->post('/profiel/mfa', ['current_password' => self::PASSWORD, 'code' => $this->code($old)])->assertSessionHasNoErrors();
        $new = $this->setupKey();
        $this->assertSame($old, $user->refresh()->mfa_secret);
        $this->post('/profiel/mfa/bevestigen', ['code' => $this->code($new)])->assertSessionHasNoErrors();
        $this->assertSame($new, $user->refresh()->mfa_secret);
        $this->post('/profiel/mfa/bevestigen', ['code' => $this->code($new)])->assertSessionHasErrors('session');
    }

    public function test_the_way_back_in_without_phone_and_codes(): void
    {
        $user = $this->withMfa();
        $user->update(['microsoft_tenant_id' => Str::uuid()->toString(), 'microsoft_id' => Str::uuid()->toString(), 'microsoft_name' => 'naam']);
        $this->assertSame(0, Artisan::call('cms:gebruiker', ['email' => $user->email]));
        $this->assertNull($user->refresh()->microsoft_id);
        $output = Artisan::output();
        $this->assertStringContainsString('MFA is uitgezet', $output);
        $this->assertSame(1, preg_match('/^Wachtwoord: (\S+)/m', $output, $match));
        $this->login(['password' => $match[1] ?? ''])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_is_refused_when_the_key_of_the_app_changed(): void
    {
        $user = $this->withMfa();
        DB::table('users')->update(['mfa_secret' => 'onleesbaar']);
        $this->login()->assertRedirect('/login/code');
        $this->post('/login/code', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertSame(0, Artisan::call('cms:gebruiker', ['email' => $user->email]));
        $this->assertFalse($user->refresh()->hasMfa());
    }

    public function test_setting_up_or_changing_mfa_ends_the_other_sessions(): void
    {
        $user = $this->user();
        $this->login()->assertRedirect('/dashboard');
        $this->get('/profiel')->assertOk();

        // As if it was turned on in another browser.
        User::query()->findOrFail($user->id)->update(['mfa_secret' => (new Google2FA)->generateSecretKey(32)]);
        $this->app->make('auth')->forgetGuards();
        $this->getJson('/updates/status')->assertUnauthorized();
        $this->assertGuest();
        $this->get('/profiel')->assertRedirect('/login');
    }

    public function test_the_cookie_of_staying_signed_in_counts_until_mfa_changes(): void
    {
        $user = $this->withMfa();
        $name = Auth::guard('web')->getRecallerName();
        $this->login(['remember' => true]);
        $cookie = $this->post('/login/code', ['code' => $this->code((string) $user->mfa_secret)])->getCookie($name)?->getValue();
        $this->assertIsString($cookie);
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->withCookie($name, $cookie)->get('/login')->assertRedirect('/dashboard');
        $this->app->make('auth')->forgetGuards();
        $this->get('/dashboard')->assertOk();
    }

    public function test_without_mfa_a_request_for_data_gets_no_page(): void
    {
        $this->actingAs($this->user())->getJson('/updates/status')->assertForbidden();
        $this->get('/contact/photo/1')->assertRedirect('/profiel');
    }

    public function test_a_colleague_can_take_mfa_off(): void
    {
        $colleague = $this->withMfa('collega@example.com');
        $me = $this->withMfa();
        $this->actingAs($me);
        $this->get("/gebruikers/{$colleague->id}")->assertInertia(static fn (AssertableInertia $page) => $page->where('mfaPath', "/gebruikers/{$colleague->id}/mfa"));
        $this->delete("/gebruikers/{$colleague->id}/mfa", ['own_password' => 'fout'])->assertSessionHasErrors('own_password');
        $this->assertTrue($colleague->refresh()->hasMfa());
        $this->delete("/gebruikers/{$colleague->id}/mfa", ['own_password' => self::PASSWORD])->assertSessionHasErrors('code');
        $this->assertTrue($colleague->refresh()->hasMfa());
        $colleague->update(['microsoft_tenant_id' => Str::uuid()->toString(), 'microsoft_id' => Str::uuid()->toString(), 'microsoft_name' => 'collega@aquatech.example']);
        $this->get('/gebruikers')->assertSee('collega@aquatech.example');
        $this->delete("/gebruikers/{$colleague->id}/mfa", ['own_password' => self::PASSWORD, 'code' => 'abcde-23456'])->assertSessionHasNoErrors();
        $this->assertFalse($colleague->refresh()->hasMfa());
        $this->assertNull($colleague->microsoft_id);
        $this->delete("/gebruikers/{$me->id}/mfa", ['own_password' => self::PASSWORD])->assertForbidden();
        $this->get('/gebruikers')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 2)->has('rows.0.cells.mfa'));
    }

    public function test_giving_somebody_access_takes_a_code(): void
    {
        $me = $this->withMfa();
        $this->actingAs($me);
        $data = ['name' => 'Nieuw', 'email' => 'nieuw@example.com', 'password' => 'een-lang-wachtwoord', 'own_password' => self::PASSWORD];
        $this->post('/gebruikers', $data)->assertSessionHasErrors('code');
        $this->post('/gebruikers', [...$data, 'code' => '000000'])->assertSessionHasErrors('code');
        // Another mistake does not use up the code.
        $code = $this->code((string) $me->mfa_secret);
        $this->post('/gebruikers', [...$data, 'code' => $code, 'email' => 'geen'])->assertSessionHasErrors('email');
        $this->assertSame(1, User::query()->count());
        $this->post('/gebruikers', [...$data, 'code' => $code])->assertSessionHasNoErrors();
        $this->assertSame(2, User::query()->count());
    }

    public function test_wrong_codes_do_not_keep_the_owner_out_and_give_one_mail_a_day(): void
    {
        app(Settings::class)->save([Settings::TENANT_ID => 'tenant', Settings::CLIENT_ID => 'client', Settings::CLIENT_SECRET => 'geheim', Settings::SENDER => 'info@example.com']);
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'token']), 'graph.microsoft.com/*' => Http::response(null, 202)]);
        $user = $this->withMfa();
        $this->login();
        for ($round = 0; $round < 6; $round++) {
            for ($i = 0; $i < 5; $i++) {
                $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors(['code' => 'Deze code klopt niet of is al gebruikt.']);
            }
            $this->travel(301)->seconds();
            $this->login();
        }
        $mails = Http::recorded(static fn (HttpRequest $sent): bool => str_ends_with($sent->url(), '/sendMail'));
        $this->assertCount(1, $mails);
        Http::assertSent(static fn (HttpRequest $sent): bool => data_get($sent->data(), 'message.toRecipients.0.emailAddress.address') === $user->email);

        // Thirty wrong codes in a day: only a recovery code works, or a new password.
        $code = fn (): string => $this->code((string) $user->mfa_secret);
        $this->post('/login/code', ['code' => $code()])->assertSessionHasErrors(['code' => 'Er zijn vandaag te veel foute codes ingevuld. Gebruik een herstelcode.']);
        for ($i = 0; $i < 6; $i++) {
            // One IPv6 connection is one visitor.
            $answer = $this->withServerVariables(['REMOTE_ADDR' => "2001:db8::{$i}"])->post('/login/code', ['code' => 'fout'])->assertSessionHasErrors('code');
        }
        $answer->assertSessionHasErrors(['code' => 'Te veel pogingen. Probeer het over 5 minuten opnieuw.']);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->post('/login/code', ['code' => 'abcde-23456'])->assertRedirect('/dashboard');
        $this->post('/logout');
        $user->refresh()->update(['password' => self::PASSWORD.'-2']);
        $this->login(['password' => self::PASSWORD.'-2']);
        $this->post('/login/code', ['code' => $code()])->assertRedirect('/dashboard');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function login(array $data = []): TestResponse
    {
        return $this->post('/login', ['email' => 'beheer@example.com', 'password' => self::PASSWORD, ...$data]);
    }

    private function setupKey(): string
    {
        $stored = session('mfa_setup');
        $secret = Crypt::decryptString(is_string($stored) ? $stored : '');
        $this->get('/profiel')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('mfa.setup.key', $secret)->where('mfa.setup.qr', static fn (string $qr): bool => str_starts_with($qr, 'data:image/svg+xml;base64,')));

        return $secret;
    }

    private function code(string $secret): string
    {
        return (new Google2FA)->oathTotp($secret, intdiv(now()->getTimestamp(), 30));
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
        return User::query()->create(['name' => 'Beheer', 'email' => $email, 'password' => self::PASSWORD]);
    }

    private function withMfa(string $email = 'beheer@example.com'): User
    {
        $user = $this->user($email);
        $user->update(['mfa_secret' => (new Google2FA)->generateSecretKey(32), 'mfa_recovery_codes' => ['abcde-23456', 'fghjk-34567']]);

        return $user;
    }
}
