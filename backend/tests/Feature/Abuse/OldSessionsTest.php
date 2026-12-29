<?php

namespace Tests\Feature\Abuse;

use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * A browser that was signed in before a change of the account, for example by somebody with a stolen password: both its open
 * session and its cookie of "Ingelogd blijven" have to end. A new way to change how somebody signs in belongs in `changes`.
 */
final class OldSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'geheim-wachtwoord';

    private const string EMAIL = 'beheer@example.com';

    private string $sessions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withMiddleware(RequireMfa::class);
        // On the disk, as on the server, so that every browser has a session of its own.
        $this->sessions = sys_get_temp_dir().'/sessions-'.bin2hex(random_bytes(4));
        File::makeDirectory($this->sessions);
        config(['session.driver' => 'file', 'session.files' => $this->sessions]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sessions);
        parent::tearDown();
    }

    /** @return array<string, array{bool, Closure(self): void}> Whether the account has MFA before, and the change. */
    public static function changes(): array
    {
        return [
            'MFA is set up' => [false, static function (self $test): void {
                $test->setUpMfa($test->signIn());
            }],
            'another phone' => [true, static function (self $test): void {
                $test->setUpMfa($test->signIn());
            }],
            'MFA is taken off by a colleague and set up again' => [true, static function (self $test): void {
                $colleague = User::query()->create(['name' => 'Collega', 'email' => 'collega@example.com', 'password' => self::PASSWORD]);
                $browser = $test->setUpMfa($test->signIn($colleague->email), $colleague->email);
                $test->travel(30)->seconds();
                $test->visit($browser, 'DELETE', '/gebruikers/'.$test->user()->id.'/mfa', ['own_password' => self::PASSWORD, 'code' => $test->code($colleague->email)])
                    ->assertSessionHasNoErrors();
                $test->assertFalse($test->user()->hasMfa());
                $test->setUpMfa($test->signIn());
            }],
            'a new password' => [true, static function (self $test): void {
                $browser = $test->signIn();
                $test->travel(30)->seconds();
                $test->visit($browser, 'POST', '/profiel', [
                    'name' => 'Beheer', 'email' => self::EMAIL, 'current_password' => self::PASSWORD, 'password' => 'een-ander-wachtwoord',
                    'password_confirmation' => 'een-ander-wachtwoord',
                ])->assertSessionHasNoErrors();
            }],
            'access is given back on the server' => [true, static function (self $test): void {
                $test->assertSame(0, Artisan::call('cms:gebruiker', ['email' => self::EMAIL]));
            }],
            'the account goes to the archive' => [true, static function (self $test): void {
                $test->user()->delete();
            }],
        ];
    }

    /** @param  Closure(self): void  $change */
    #[DataProvider('changes')]
    public function test_a_browser_from_before_the_change_is_out(bool $hasMfa, Closure $change): void
    {
        User::query()->create(['name' => 'Beheer', 'email' => self::EMAIL, 'password' => self::PASSWORD]);
        if ($hasMfa) {
            $this->user()->update(['mfa_secret' => (new Google2FA)->generateSecretKey(32), 'mfa_recovery_codes' => ['abcde-23456']]);
        }
        $old = $this->signIn();
        $remember = Auth::guard('web')->getRecallerName();
        $this->assertArrayHasKey($remember, $old);
        $this->visit($old, 'GET', '/profiel')->assertOk();
        $onlyRemembered = [$remember => $old[$remember]];
        $this->travel(30)->seconds();

        $before = $this->user()->only(['password', 'mfa_secret']);
        $change($this);
        $this->assertNotSame($before, User::query()->withTrashed()->where('email', self::EMAIL)->firstOrFail()->only(['password', 'mfa_secret']));

        foreach ([$old, $onlyRemembered] as $browser) {
            $this->visit($browser, 'GET', '/updates/status', json: true)->assertUnauthorized();
            $this->visit($browser, 'GET', '/profiel')->assertRedirect('/login');
            $this->visit($browser, 'POST', '/profiel/mfa', ['current_password' => self::PASSWORD])->assertRedirect('/login');
        }
    }

    /** @return array<string, string> The cookies of a new browser that is signed in and stays so. */
    private function signIn(string $email = self::EMAIL): array
    {
        $browser = [];
        $this->visit($browser, 'POST', '/login', ['email' => $email, 'password' => self::PASSWORD, 'remember' => true])->assertSessionHasNoErrors();
        if (User::query()->where('email', $email)->firstOrFail()->hasMfa()) {
            $this->visit($browser, 'POST', '/login/code', ['code' => $this->code($email)])->assertRedirect('/dashboard');
        }

        return $browser;
    }

    /**
     * @param  array<string, string>  $browser
     * @return array<string, string>
     */
    private function setUpMfa(array $browser, string $email = self::EMAIL): array
    {
        $this->travel(30)->seconds();
        $code = $this->user($email)->hasMfa() ? $this->code($email) : null;
        $this->visit($browser, 'POST', '/profiel/mfa', ['current_password' => self::PASSWORD, 'code' => $code])->assertSessionHasNoErrors();
        $key = $this->visit($browser, 'GET', '/profiel')->assertOk()->inertiaProps('mfa.setup.key');
        $this->assertIsString($key);
        $this->visit($browser, 'POST', '/profiel/mfa/bevestigen', ['code' => $this->codeOf($key)])->assertSessionHasNoErrors();
        $this->visit($browser, 'GET', '/dashboard')->assertOk();

        return $browser;
    }

    private function user(string $email = self::EMAIL): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function code(string $email = self::EMAIL): string
    {
        return $this->codeOf((string) $this->user($email)->mfa_secret);
    }

    private function codeOf(string $secret): string
    {
        return (new Google2FA)->oathTotp($secret, intdiv(now()->getTimestamp(), 30));
    }

    /**
     * One request with only the cookies of this browser, which keeps the new ones.
     *
     * @param  array<string, string>  $browser
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function visit(array &$browser, string $method, string $address, array $data = [], bool $json = false): TestResponse
    {
        // What the previous request left in the memory of the test.
        $this->app->make('auth')->forgetGuards();
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->withCookies($browser)->withCredentials();
        $answer = $json ? $this->json($method, $address, $data) : $this->call($method, $address, $data, $this->prepareCookiesForRequest());
        foreach ($answer->headers->getCookies() as $cookie) {
            $value = $answer->getCookie($cookie->getName())?->getValue();
            if ($cookie->isCleared() || ! is_string($value)) {
                unset($browser[$cookie->getName()]);
            } else {
                $browser[$cookie->getName()] = $value;
            }
        }

        return $answer;
    }
}
