<?php

namespace Tests\Feature\Contact;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Contact\Turnstile;
use App\Domains\Contact\TurnstileController;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const string ADDRESS = '/contact/vraag/indienen';

    private const string VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const string SITE_KEY = '0x4AAAAAAAsitekey';

    private const string SECRET = '0x4AAAAAAAsecret-of-the-widget';

    private const array GOOD = ['success' => true, 'error-codes' => [], 'action' => 'contact', 'hostname' => 'localhost'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_without_keys_the_form_works_as_before(): void
    {
        $this->send()->assertOk();
        // Half filled in is off too.
        app(Settings::class)->save([Settings::TURNSTILE_KEY => self::SITE_KEY]);
        $this->send()->assertOk();
        $this->get('/contact')->assertOk()->assertDontSee('name="turnstile"', false);
        Http::assertNothingSent();
    }

    public function test_a_form_with_a_good_token_arrives(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => Http::response(self::GOOD)]);
        $this->send('token')->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame(1, ContactRequest::query()->count());
        Http::assertSent(static fn (Request $sent): bool => $sent->data() === ['secret' => self::SECRET, 'response' => 'token']);
        $this->get('/contact')->assertSee('<meta name="turnstile" content="'.self::SITE_KEY.'">', false)->assertDontSee(self::SECRET);
    }

    public function test_a_form_without_a_good_token_is_refused(): void
    {
        $this->turnOn();
        $answers = [
            'missing' => ['success' => false, 'error-codes' => ['missing-input-response']],
            'made up' => ['success' => false, 'error-codes' => ['invalid-input-response']],
            'used before' => ['success' => false, 'error-codes' => ['timeout-or-duplicate']],
            'malformed' => ['success' => false, 'error-codes' => ['bad-request']],
            'other site' => [...self::GOOD, 'hostname' => 'example.com'],
            'other form' => [...self::GOOD, 'action' => 'login'],
        ];
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $sequence->push($answer);
        }
        Http::fake([self::VERIFY => $sequence]);
        $visitor = 0;
        foreach (array_keys($answers) as $case) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.++$visitor]);
            $this->send($case === 'missing' ? null : 'token')->assertStatus(422)->assertJsonStructure(['errors' => ['form']]);
        }
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_strange_tokens_are_refused_without_asking_cloudflare(): void
    {
        $this->turnOn();
        foreach ([str_repeat('a', 2049), ['token'], 12] as $token) {
            $this->send($token)->assertStatus(422);
        }
        Http::assertNothingSent();
        $this->assertSame(0, ContactRequest::query()->count());
    }

    /** No visitor may be lost because of Cloudflare, and after one failure the next ones do not wait for it. */
    public function test_when_cloudflare_is_down_the_form_arrives(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => Http::sequence()->pushFailedConnection()->push('<html>', 503)->push(self::GOOD)]);
        $this->send()->assertOk();
        $this->send('token')->assertOk();
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        $this->send('token')->assertOk();
        $this->send('token')->assertOk();
        Http::assertSentCount(2);
        $this->travel(61)->seconds();
        $this->send('token')->assertOk();
        Http::assertSentCount(3);
        $this->assertSame(5, ContactRequest::query()->count());
    }

    public function test_a_secret_that_stopped_working_is_shown_in_the_admin(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => Http::response(['success' => false, 'error-codes' => ['invalid-input-secret']])]);
        $this->send('token')->assertOk();
        $this->assertSame(1, ContactRequest::query()->count());
        $this->actingAs($this->user())->get(TurnstileController::PATH)
            ->assertInertia(static fn (AssertableInertia $page) => $page->whereType('problem', 'string'));
    }

    /** The limit for the whole site is for forms that passed, and one visitor cannot keep the server busy with questions. */
    public function test_refused_forms_do_not_close_the_form_for_others(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => static fn (Request $sent) => Http::response(
            $sent->data()['response'] === 'good' ? self::GOOD : ['success' => false, 'error-codes' => ['invalid-input-response']],
        )]);
        for ($i = 0; $i < 310; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.'.intdiv($i, 250).'.'.($i % 250 + 1)])->send('bad')->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->send('good')->assertOk();

        $asked = count(Http::recorded());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        for ($i = 0; $i < 8; $i++) {
            $last = $this->send('bad');
        }
        $last->assertStatus(429);
        Http::assertSentCount($asked + 5);
    }

    public function test_wrong_fields_do_not_use_up_the_token(): void
    {
        $this->turnOn();
        $this->postJson(self::ADDRESS, [Turnstile::FIELD => 'token'])->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        Http::assertNothingSent();
    }

    public function test_without_javascript_the_visitor_hears_that_it_did_not_arrive(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => Http::response(['success' => false, 'error-codes' => ['missing-input-response']])]);
        $this->post(self::ADDRESS, self::form())->assertStatus(422)->assertSee('niet verstuurd')->assertSee('JavaScript');
    }

    public function test_only_keys_that_just_worked_are_saved(): void
    {
        $this->get(TurnstileController::PATH)->assertRedirect('/login');
        $keys = [Settings::TURNSTILE_KEY => self::SITE_KEY, Settings::TURNSTILE_SECRET => self::SECRET];
        $this->actingAs($this->user())->from(TurnstileController::PATH);
        Http::fake([self::VERIFY => Http::sequence()
            ->push(['success' => false, 'error-codes' => ['invalid-input-secret']])
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
            ->push([...self::GOOD, 'hostname' => 'example.com'])
            ->push(self::GOOD)]);

        $this->post(TurnstileController::PATH, [])->assertSessionHasErrors(array_keys($keys));
        $this->post(TurnstileController::PATH, [...$keys, Settings::TURNSTILE_SECRET => self::SITE_KEY, Turnstile::FIELD => 'token'])->assertSessionHasErrors(Settings::TURNSTILE_SECRET);
        $this->post(TurnstileController::PATH, [...$keys, Settings::TURNSTILE_KEY => '"><script>', Turnstile::FIELD => 'token'])->assertSessionHasErrors(Settings::TURNSTILE_KEY);
        $this->post(TurnstileController::PATH, $keys)->assertSessionHasErrors('test');
        Http::assertNothingSent();
        for ($i = 0; $i < 3; $i++) {
            $this->post(TurnstileController::PATH, [...$keys, Turnstile::FIELD => 'token'])->assertSessionHasErrors('test');
        }
        $this->assertSame(0, Setting::query()->whereIn('name', array_keys($keys))->count());

        $this->post(TurnstileController::PATH, [...$keys, Turnstile::FIELD => 'token'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $saved = Setting::query()->where('name', Settings::TURNSTILE_SECRET)->sole()->value;
        $this->assertStringNotContainsString(self::SECRET, $saved);
        $this->assertSame(self::SECRET, app(Settings::class)->get(Settings::TURNSTILE_SECRET));
        $this->get(TurnstileController::PATH)->assertOk()->assertDontSee(self::SECRET)
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('TurnstilePage', false)->where('siteKey', self::SITE_KEY)->where('problem', null));

        $this->delete(TurnstileController::PATH)->assertSessionHas('status');
        $this->assertSame('', app(Turnstile::class)->siteKey());
    }

    private function turnOn(): void
    {
        app(Turnstile::class)->save(self::SITE_KEY, self::SECRET);
    }

    /** @return TestResponse<Response> */
    private function send(mixed $token = null): TestResponse
    {
        return $this->postJson(self::ADDRESS, [...self::form(), ...($token === null ? [] : [Turnstile::FIELD => $token])]);
    }

    /** @return array<string, string> */
    private static function form(): array
    {
        return ['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo'];
    }

    private function user(): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
    }
}
