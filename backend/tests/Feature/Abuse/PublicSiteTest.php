<?php

namespace Tests\Feature\Abuse;

use App\Domains\Cms\Http\CmsPage;
use App\Domains\Contact\ContactRequest;
use App\Domains\Settings\Settings;
use App\Domains\Site\PageCache;
use App\Domains\Statistics\ContactClick;
use App\Domains\Statistics\CookieAnswer;
use App\Domains\Statistics\PageView;
use App\Domains\Statistics\Source;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** What somebody can do without a login, on purpose and without end (docs/abuse-checks.md). */
final class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    private const string FORM = 'contact/vraag/indienen';

    /**
     * The public addresses that do not come from the page cache, each with the test that asks too much of it. A new one belongs
     * here with a test of its own.
     */
    private const array TESTED = [
        self::FORM => 'test_the_form_has_a_limit_for_all_visitors_together',
        'contact/adres' => 'test_the_address_lookup_has_a_limit_for_all_visitors_together',
        'bezoek' => 'test_the_visit_count_does_not_grow_with_made_up_visits',
        'keuze' => 'test_the_cookie_count_does_not_grow_with_made_up_answers',
        'contactwijze' => 'test_the_count_of_calls_does_not_grow_with_made_up_clicks',
        'health' => 'test_the_health_check_does_its_work_once',
        'health/logs' => 'test_guessing_the_token_of_the_monitor_has_a_limit',
        'storage/images/{file}' => 'test_made_up_requests_leave_nothing_in_the_cache',
        '{file}' => 'test_made_up_requests_leave_nothing_in_the_cache',
        'hvtberegening/{slug}' => 'test_made_up_old_addresses_are_cheap_and_never_lead_to_another_site',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_every_public_address_with_work_behind_it_has_a_test_here(): void
    {
        $open = [];
        foreach ($this->publicRoutes() as $route) {
            if (ltrim((string) $route->getControllerClass(), '\\') === RedirectController::class) {
                continue;
            }
            if (array_diff($route->methods(), ['GET', 'HEAD']) !== [] || in_array(PageCache::class, $route->excludedMiddleware(), true)) {
                $open[] = $route->uri();
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::TESTED), array_values(array_unique($open)));
        foreach (self::TESTED as $test) {
            $this->assertTrue(method_exists($this, $test), $test);
        }
    }

    public function test_the_form_has_a_limit_for_all_visitors_together(): void
    {
        $refused = 0;
        for ($i = 0; $i < 310; $i++) {
            $status = $this->visitor($i)->postJson('/'.self::FORM, $this->form("v{$i}"))->status();
            $this->assertContains($status, [200, 429]);
            $refused += $status === 429 ? 1 : 0;
        }
        $this->assertGreaterThan(0, $refused);
        $this->assertSame(310 - $refused, ContactRequest::query()->count());
    }

    public function test_the_address_lookup_has_a_limit_for_all_visitors_together(): void
    {
        Http::fake(['api.pdok.nl/*' => Http::response(['response' => ['docs' => []]])]);
        for ($i = 0; $i < 610; $i++) {
            $last = $this->visitor($i)->getJson('/contact/adres?postcode=1234AB&house_number='.($i + 1))->status();
        }
        $this->assertSame(429, $last);
        $this->assertLessThan(610, count(Http::recorded()));
    }

    public function test_the_health_check_does_its_work_once(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        config(['inertia.ssr.enabled' => true]);
        for ($i = 0; $i < 100; $i++) {
            $this->visitor($i)->getJson("/health?{$i}")->assertOk();
        }
        Http::assertSentCount(1);
    }

    /** More about that token in Monitor\MonitorTest. */
    public function test_guessing_the_token_of_the_monitor_has_a_limit(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        foreach (['/health', '/health/logs'] as $address) {
            for ($i = 0; $i < 70; $i++) {
                // One IPv6 network is one visitor.
                $last = $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::'.dechex($i + 1)])->withToken("guess{$i}")->getJson($address)->status();
            }
            $this->assertSame(429, $last);
        }
        Http::assertNothingSent();
    }

    public function test_the_visit_count_does_not_grow_with_made_up_visits(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->visitor($i)->withHeader('User-Agent', "Mozilla/5.0 {$i}")
                ->post('/bezoek', ['path' => '/'.Str::random(), 'from' => 'https://'.Str::random().'.example/', 'campaign' => Str::random()])
                ->assertNoContent();
        }
        $this->assertGreaterThan(0, PageView::query()->count());
        $this->assertLessThanOrEqual(count(Source::cases()) + 1, PageView::query()->count());
    }

    public function test_the_cookie_count_does_not_grow_with_made_up_answers(): void
    {
        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/140.0'];
        for ($i = 0; $i < 50; $i++) {
            $this->visitor($i)->post('/keuze', ['event' => Str::random(), 'day' => Str::random()], $browser)->assertNoContent();
            // One IPv6 network is one visitor.
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::'.dechex($i + 1)])->post('/keuze', ['event' => 'agreed'], $browser)->assertNoContent();
        }
        $this->assertSame([20], CookieAnswer::query()->pluck('times')->all());
    }

    public function test_the_count_of_calls_does_not_grow_with_made_up_clicks(): void
    {
        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/140.0'];
        for ($i = 0; $i < 50; $i++) {
            $this->visitor($i)->post('/contactwijze', ['event' => Str::random(), 'day' => Str::random()], $browser)->assertNoContent();
            // One IPv6 network is one visitor.
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::'.dechex($i + 1)])->post('/contactwijze', ['event' => 'phone'], $browser)->assertNoContent();
        }
        $this->assertSame([10], ContactClick::query()->pluck('times')->all());
    }

    /** Whoever fills in the form chooses the address, so that mail may not carry anything else that was typed. */
    public function test_a_mail_to_a_visitor_is_the_same_whatever_was_filled_in(): void
    {
        app(Settings::class)->save([
            Settings::RECIPIENTS => 'bedrijf@example.com', Settings::SENDER => 'info@example.com',
            Settings::TENANT_ID => 'tenant', Settings::CLIENT_ID => 'client', Settings::CLIENT_SECRET => 'secret',
        ]);
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'token']), 'graph.microsoft.com/*' => Http::response(null, 202)]);
        foreach (['eerste', 'tweede'] as $i => $typed) {
            $this->visitor($i)->postJson('/'.self::FORM, $this->form($typed))->assertOk();
        }
        $this->artisan('aanvragen:mailen');

        $mails = Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail')
            && data_get($sent->data(), 'message.toRecipients.0.emailAddress.address') !== 'bedrijf@example.com')
            ->map(static fn (array $pair): string => (string) json_encode($pair[0]->data()))->values();
        $this->assertCount(2, $mails);
        $this->assertSame($mails[0], str_replace('tweede@example.com', 'eerste@example.com', (string) $mails[1]));
    }

    public function test_made_up_requests_leave_nothing_in_the_cache(): void
    {
        $path = sys_get_temp_dir().'/abuse-'.bin2hex(random_bytes(4));
        config([
            'cache.default' => 'file', 'cache.stores.file.path' => "{$path}/data", 'cache.stores.file.lock_path' => "{$path}/locks",
            'cache.stores.pages' => ['driver' => 'file', 'path' => "{$path}/pages"],
        ]);
        try {
            $this->makeUpRequests();
            $before = count(File::allFiles($path));
            $this->assertGreaterThan(0, $before);
            $this->makeUpRequests();
            $this->assertCount($before, File::allFiles($path));
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_made_up_old_addresses_are_cheap_and_never_lead_to_another_site(): void
    {
        $long = str_repeat('a%25_', 300);
        foreach (['//evil.example', '%2F%2Fevil.example', '/%5Cevil.example', '%0d%0aSet-Cookie:%20a=b', 'https:%2F%2Fevil.example', $long, '%FF', 'zwolle%0d%0aX:%20y', 'zwolle?//evil.example', 'zwolle/..//evil.example'] as $made) {
            foreach (['hvtberegening', 'beregening'] as $folder) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $answer = $this->get("/{$folder}/{$made}");
                $this->assertLessThan(500, $answer->getStatusCode(), $made);
                // A real page takes 10, an address that is made up at most three.
                $this->assertLessThanOrEqual(12, count(DB::getQueryLog()), $made);
                $to = $answer->headers->get('Location') ?? '/';
                $this->assertMatchesRegularExpression('~^/(?![/\\\\])[^\s]*$~D', str_replace('http://localhost', '', $to), $made);
                $this->assertFalse($answer->headers->has('X'));
            }
        }
    }

    /** Every public page, in ways that nobody can count: other parameters, questions, headers and ways to write the address. */
    private function makeUpRequests(): void
    {
        $manifest = public_path('build/manifest.json');
        $visit = ['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifest) ? (string) hash_file('xxh128', $manifest) : ''];
        $uris = ['/'.Arr::first(app(PageCache::class)->knownPaths(), static fn (string $path): bool => str_starts_with($path, 'beregening/'))];
        foreach ($this->publicRoutes() as $route) {
            if (in_array('GET', $route->methods(), true)) {
                $uris[] = '/'.ltrim(str_replace(['{file}', '{slug}'], [Str::random(12).'.png', Str::random(12)], $route->uri()), '/');
            }
        }
        foreach ($uris as $uri) {
            $random = Str::random(12);
            // One letter as %xx, another one each time, and capitals in the last part.
            $letters = array_keys(array_filter(str_split($uri), ctype_alpha(...)));
            $at = $letters === [] ? null : $letters[array_rand($letters)];
            $encoded = $at === null ? $uri : substr_replace($uri, '%'.bin2hex($uri[$at]), $at, 1);
            $last = basename($uri);
            $capitals = substr($uri, 0, -strlen($last)).implode('', array_map(static fn (string $letter): string => random_int(0, 1) === 1 ? strtoupper($letter) : $letter, str_split($last)));
            foreach ([$uri, "{$uri}?{$random}", $encoded, $capitals, "{$uri}/", "/{$uri}"] as $address) {
                $this->flushHeaders()->get($address);
                $this->get('http://aquatechservice.nl:'.random_int(1000, 9000).'/over-ons', $visit);
                $this->get($address, [...$visit, 'X-Forwarded-Host' => "{$random}.example", 'Accept-Language' => $random]);
                $this->get($address, [...$visit, 'X-Inertia-Partial-Component' => $random, 'X-Inertia-Partial-Data' => $random]);
            }
        }
    }

    /** @return list<Route> */
    private function publicRoutes(): array
    {
        // Makes the groups of middleware.
        $this->app->make(Kernel::class);

        return array_values(array_filter(
            $this->app->make(Router::class)->getRoutes()->getRoutes(),
            // `up` is the health check of Laravel, and `storage/{path}` its signed links to the local disk.
            static fn (Route $route): bool => ! in_array(CmsPage::class, $route->gatherMiddleware(), true)
                && ! in_array($route->uri(), ['up', 'storage/{path}'], true),
        ));
    }

    /** Another visitor for each number. */
    private function visitor(int $number): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '198.18.'.intdiv($number, 200).'.'.($number % 200 + 1)]);
    }

    /**
     * The form with the same text in every field, also in those that a later version adds to the table.
     *
     * @return array<string, string>
     */
    private function form(string $typed): array
    {
        $fields = array_diff(Schema::getColumnListing('contact_requests'), ['photo']);

        return [
            ...array_fill_keys($fields, $typed),
            'postcode' => $typed, 'house_number' => $typed, 'suffix' => $typed, 'name' => $typed, 'subject' => $typed,
            'email' => "{$typed}@example.com",
        ];
    }
}
