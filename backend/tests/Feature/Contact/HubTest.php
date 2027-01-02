<?php

namespace Tests\Feature\Contact;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Contact\Hub;
use App\Domains\Contact\HubController;
use App\Domains\Contact\HubFigures;
use App\Domains\Contact\HubQueue;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use App\Support\Health;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class HubTest extends TestCase
{
    use RefreshDatabase;

    private const string ADDRESS = 'https://hub.example.com'.Hub::PATH;

    private const array FORM = ['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo'];

    /** What the Hub answers now; 0 is no answer. */
    private int $status = 201;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->freezeSecond();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([self::ADDRESS => function (): PromiseInterface {
            if ($this->status === 0) {
                throw new ConnectionException('No answer.');
            }

            return Http::response(in_array($this->status, [200, 201], true) ? ['number' => 'AV-0007'] : ['message' => 'nee'], $this->status, ['Location' => 'https://elders.example.com/']);
        }]);
    }

    public function test_a_request_goes_to_the_hub_with_all_that_was_filled_in(): void
    {
        $this->connect();
        $this->withHeader('Accept', 'application/json')->post('/contact/vraag/indienen', [...self::FORM, 'phone' => '0341 000000', 'address' => 'Teststraat 1', 'photo' => UploadedFile::fake()->create('tuin.jpg', 20, 'image/jpeg')])->assertOk();
        // Not while the visitor waits.
        Http::assertNothingSent();
        $request = ContactRequest::query()->sole();
        $this->forward();
        Http::assertSentCount(1);
        Http::assertSent(static function (Request $sent) use ($request): bool {
            $parts = array_column($sent->data(), 'contents', 'name');
            unset($parts['photo']);

            return $sent->hasHeader('Authorization', 'Bearer '.str_repeat('a', 64)) && $sent->hasFile('photo') && $parts === [
                'key' => $request->refresh()->hub_key, 'kind' => 'aanvraag', 'name' => 'Test Bezoeker', 'email' => 'bezoeker@example.com',
                'phone' => '0341 000000', 'address' => 'Teststraat 1', 'message' => 'Hallo', 'sent_at' => $request->created_at?->toIso8601String(),
            ];
        });
        $this->assertSame('AV-0007', $request->hub_number);
        $this->travel(2)->days();
        $this->forward();
        Http::assertSentCount(1);
    }

    public function test_a_hub_that_is_away_gets_every_request_later_with_the_same_key(): void
    {
        $this->connect();
        [$first, $second] = [$this->request(), $this->request()];
        $keys = [];
        foreach ([0, 503, 302, 401, 429, 200] as $round => $this->status) {
            $this->forward();
            $this->travel(3)->hours();
            $keys[] = $first->refresh()->hub_key;
            $this->assertSame($this->status === 200, $first->hub_number !== null, "round {$round}");
        }
        $this->assertCount(1, array_unique($keys));
        $this->assertNotNull($first->hub_key);
        $this->assertSame('AV-0007', $second->refresh()->hub_number);
        $this->assertNotSame($first->hub_key, $second->hub_key);
        $this->assertNull($first->hub_error);
    }

    public function test_a_hub_that_is_away_is_asked_once_a_round_and_less_and_less(): void
    {
        $this->connect();
        for ($i = 0; $i < 20; $i++) {
            $this->request();
        }
        $this->status = 503;
        $this->forward();
        Http::assertSentCount(1);

        ContactRequest::query()->where('id', '>', ContactRequest::query()->min('id'))->forceDelete();
        // Two days of rounds of half a minute.
        for ($minutes = 0; $minutes < 2880; $minutes += 5) {
            $this->travel(5)->minutes();
            $this->forward();
        }
        $this->assertLessThan(60, count(Http::recorded()));
    }

    public function test_a_request_that_the_hub_refuses_does_not_hold_up_the_others(): void
    {
        $this->connect();
        $this->request();
        $this->request();
        $this->status = 422;
        $this->forward();
        Http::assertSentCount(2);
        $this->assertSame(2, ContactRequest::query()->where('hub_error', Hub::REFUSED)->count());
        // The monitor stays free for a Hub that is away.
        $this->travel(2)->hours();
        $this->assertSame(0, app(HubQueue::class)->late());
    }

    public function test_only_requests_since_the_connection_go(): void
    {
        $this->request();
        $this->forward();
        $this->travel(1)->minutes();
        $this->connect();
        $this->request(['old_id' => 12]);
        $this->request()->delete();
        $this->forward();
        Http::assertNothingSent();
    }

    public function test_what_came_in_while_it_was_off_goes_after_a_new_connection(): void
    {
        $this->login();
        $this->status = 422;
        $this->save()->assertSessionHasNoErrors();
        $this->delete(HubController::PATH)->assertRedirect();
        $request = $this->request();
        $this->travel(1)->hours();
        $this->forward();
        $this->assertNull($request->refresh()->hub_key);
        $this->save()->assertSessionHasNoErrors();
        $this->status = 201;
        $this->forward();
        $this->assertSame('AV-0007', $request->refresh()->hub_number);
    }

    public function test_two_processes_never_take_the_same_request(): void
    {
        $this->connect();
        $this->request();
        $queue = app(HubQueue::class);
        $this->assertNotNull($queue->take());
        $this->assertNull($queue->take());
    }

    public function test_the_monitor_and_the_screens_tell_that_requests_wait(): void
    {
        $this->connect();
        $request = $this->request();
        $this->status = 401;
        $this->forward();
        $health = static fn (): bool => in_array('hub', app(Health::class)->problems(), true);
        $this->assertFalse($health());
        $this->travel(61)->minutes();
        $this->assertTrue($health());
        $this->login();
        $this->get(HubController::PATH)->assertInertia(static fn (AssertableInertia $page): AssertableInertia => $page->where('late', 1)->where('isOn', true)->etc());
        $this->get("/contact/edit/{$request->id}")->assertInertia(static fn (AssertableInertia $page): AssertableInertia => $page
            ->where('contact.hub', 'Nog niet in de Hub. De Hub kent het token niet. Maak in de Hub een nieuw token.')->etc());
        // A new token is tried and helps at once.
        $this->status = 422;
        $this->save()->assertSessionHasNoErrors();
        $this->status = 201;
        $this->forward();
        $this->assertSame('In de Hub als AV-0007.', $request->refresh()->hubStatus());
        $this->assertFalse($health());
    }

    public function test_only_a_connection_that_works_is_saved(): void
    {
        $this->login();
        // Without an answer nothing is recorded: six of the seven.
        foreach ([0, 302, 401, 404, 429, 500, 200] as $this->status) {
            $this->save()->assertSessionHasErrors('test');
        }
        Http::assertSentCount(6);
        foreach (['http://hub.example.com'.Hub::PATH, 'https://hub.example.com/', 'https://a@hub.example.com'.Hub::PATH, 'https://hub.example.com:8443'.Hub::PATH, 'https://10.0.0.1'.Hub::PATH, 'https://localhost'.Hub::PATH, self::ADDRESS."\n"] as $address) {
            if (trim($address) !== self::ADDRESS) {
                $this->save([Settings::HUB_ADDRESS => $address])->assertSessionHasErrors(Settings::HUB_ADDRESS);
            }
        }
        $this->save([Settings::HUB_TOKEN => 'kort'])->assertSessionHasErrors(Settings::HUB_TOKEN);
        Http::assertSentCount(6);
        $this->assertFalse(app(Hub::class)->isOn());

        $this->status = 422;
        $this->save()->assertSessionHasNoErrors();
        $this->assertTrue(app(Hub::class)->isOn());
        $this->assertStringNotContainsString(str_repeat('a', 64), Setting::query()->pluck('value')->toJson());
        $this->assertStringNotContainsString(str_repeat('a', 64), (string) $this->get(HubController::PATH)->getContent());

        $this->delete(HubController::PATH)->assertRedirect();
        $this->assertFalse(app(Hub::class)->isOn());
    }

    private function connect(): void
    {
        app(Settings::class)->save([Settings::HUB_ADDRESS => self::ADDRESS, Settings::HUB_TOKEN => str_repeat('a', 64), Settings::HUB_SINCE => now()->toIso8601String()]);
    }

    /** @param  array<string, mixed>  $more */
    private function request(array $more = []): ContactRequest
    {
        return ContactRequest::query()->create([...self::FORM, ...$more]);
    }

    private function forward(): void
    {
        // The figures go along with the same command and have their own test.
        Cache::put(HubFigures::NEXT, true);
        $this->assertSame(0, Artisan::call('aanvragen:doorsturen'));
    }

    private function login(): void
    {
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    /**
     * @param  array<string, string>  $data
     * @return TestResponse<Response>
     */
    private function save(array $data = []): TestResponse
    {
        Cache::flush();

        return $this->post(HubController::PATH, [Settings::HUB_ADDRESS => self::ADDRESS, Settings::HUB_TOKEN => str_repeat('a', 64), 'own_password' => 'geheim-wachtwoord', ...$data]);
    }
}
