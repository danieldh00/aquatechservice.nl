<?php

namespace Tests\Feature\SearchConsole;

use App\Domains\Cms\User;
use App\Domains\SearchConsole\ConnectionController;
use App\Domains\SearchConsole\FiguresController;
use App\Domains\SearchConsole\SearchPages;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class SearchConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const string EMAIL = 'website@aquatech-zoek-1.iam.gserviceaccount.com';

    private const string DOMAIN = 'sc-domain:aquatechservice.nl';

    private const string CONNECT = 'https://aquatechservice.nl'.ConnectionController::PATH.'/controleren';

    private const string API = 'https://searchconsole.googleapis.com/';

    private static string $key = '';

    private static string $public = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $pair = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($pair);
        openssl_pkey_export($pair, $key);
        $details = openssl_pkey_get_details($pair);
        self::assertIsString($key);
        self::assertIsArray($details);
        self::assertIsString($details['key']);
        [self::$key, self::$public] = [$key, $details['key']];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['inertia.testing.ensure_pages_exist' => false]);
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_the_screens_need_a_login(): void
    {
        auth()->logout();
        $this->get(ConnectionController::PATH)->assertRedirect('/login');
        $this->get(FiguresController::PATH)->assertRedirect('/login');
        $this->post(FiguresController::PATH.'/indexering')->assertRedirect('/login');
    }

    public function test_the_key_is_tried_and_kept_encrypted_and_never_shown(): void
    {
        $this->fakeGoogle([]);

        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key, 'token_uri' => 'https://elders.example/token'])->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            [$head, $claim, $signature] = explode('.', self::text($request['assertion']));
            $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
            $claims = (array) json_decode($decode($claim), true);

            return $request->url() === 'https://oauth2.googleapis.com/token'
                && openssl_verify("{$head}.{$claim}", $decode($signature), self::$public, OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === self::EMAIL
                && $claims['aud'] === 'https://oauth2.googleapis.com/token'
                && $claims['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly';
        });
        $this->assertSame(self::$key, app(Settings::class)->get(Settings::SEARCH_KEY));
        $this->assertStringNotContainsString('PRIVATE KEY', Setting::query()->findOrFail(Settings::SEARCH_KEY)->value);
        $this->get(ConnectionController::PATH)->assertDontSee('PRIVATE KEY')
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('SearchConsolePage', false)->where('email', self::EMAIL)->where('site', ''));
    }

    /** @param  array<string, mixed>  $content */
    #[TestWith([[]])]
    #[TestWith([['client_email' => 'iemand@example.com', 'private_key' => 'sleutel']])]
    #[TestWith([['client_email' => self::EMAIL, 'private_key' => 'file:///etc/passwd']])]
    #[TestWith([['client_email' => self::EMAIL, 'private_key' => '-----BEGIN PRIVATE KEY-----']])]
    public function test_another_file_is_refused(array $content): void
    {
        $this->upload($content)->assertSessionHasErrors('key');
        Http::assertNothingSent();
        $this->assertSame('', app(Settings::class)->get(Settings::SEARCH_EMAIL));
    }

    public function test_a_key_that_google_does_not_know_is_not_kept(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key])->assertSessionHasErrors(['key' => 'Google kent deze sleutel niet of niet meer. Maak een nieuwe.']);
        $this->assertSame('', app(Settings::class)->get(Settings::SEARCH_KEY));
    }

    public function test_it_takes_the_property_of_the_whole_domain(): void
    {
        $this->connected('');
        $this->fakeGoogle(['webmasters/v3/sites' => ['siteEntry' => [
            ['siteUrl' => 'https://aquatechservice.nl/', 'permissionLevel' => 'siteFullUser'],
            ['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => self::DOMAIN, 'permissionLevel' => 'siteFullUser'],
        ]]]);
        $this->post(ConnectionController::PATH.'/controleren')->assertSessionHasNoErrors();
        $this->assertSame(self::DOMAIN, app(Settings::class)->get(Settings::SEARCH_SITE));

        $this->delete(ConnectionController::PATH);
        $this->assertSame('', app(Settings::class)->get(Settings::SEARCH_KEY));
    }

    public function test_without_access_the_site_proves_itself_with_a_file(): void
    {
        $this->connected('');
        $file = 'google12cfc68677988bb4.html';
        $steps = [];
        Http::fake(function (Request $request) use ($file, &$steps) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                $claim = (array) json_decode((string) base64_decode(strtr(explode('.', self::text($request['assertion']))[1], '-_', '+/'), true), true);

                return Http::response(['access_token' => str_contains(self::text($claim['scope']), 'verify_only') ? 'owner' : 'token']);
            }
            $step = $request->method().' '.$request->url();
            $steps[] = $step;
            self::assertSame([$request->method() === 'GET' ? 'Bearer token' : 'Bearer owner'], $request->header('Authorization'));
            $site = ['type' => 'SITE', 'identifier' => 'https://aquatechservice.nl/'];
            if (str_ends_with($step, '/token')) {
                self::assertSame(['site' => $site, 'verificationMethod' => 'FILE'], $request->data());

                return Http::response(['method' => 'FILE', 'token' => $file]);
            }
            if (str_contains($step, 'webResource')) {
                // At this moment Google reads the file.
                self::assertSame($file, app(Settings::class)->get(Settings::SEARCH_FILE));
                self::assertSame(['site' => $site], $request->data());

                return Http::response(['id' => 'https%3A%2F%2Faquatechservice.nl%2F']);
            }

            // Google expects no body here.
            self::assertSame('', $request->method() === 'PUT' ? $request->body() : '');

            return $request->method() === 'PUT' ? Http::response('', 204) : Http::response(['siteEntry' => [['siteUrl' => self::DOMAIN, 'permissionLevel' => 'siteUnverifiedUser']]]);
        });

        $this->post(self::CONNECT)->assertSessionHasNoErrors();

        $this->assertSame([
            'GET '.self::API.'webmasters/v3/sites',
            'POST https://www.googleapis.com/siteVerification/v1/token',
            'POST https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod=FILE',
            'PUT '.self::API.'webmasters/v3/sites/https%3A%2F%2Faquatechservice.nl%2F',
        ], $steps);
        $this->assertSame('https://aquatechservice.nl/', app(Settings::class)->get(Settings::SEARCH_SITE));
        auth()->logout();
        $this->get('/'.$file)->assertOk()->assertContent("google-site-verification: {$file}")->assertCookieMissing('laravel_session');
        $this->get('/google00000.html')->assertNotFound();

        // A new key of the same account keeps the proof, without the connection it is gone.
        $this->actingAs(User::query()->firstOrFail());
        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key]);
        $this->get('/'.$file)->assertOk();
        $this->delete(ConnectionController::PATH);
        $this->get('/'.$file)->assertNotFound();
    }

    public function test_another_server_does_not_try_to_prove_the_site(): void
    {
        $this->connected('');
        $this->fakeGoogle(['webmasters/v3/sites' => []]);
        $this->post('https://test.example'.ConnectionController::PATH.'/controleren')->assertSessionHasErrors('site');
        $this->assertSame('', app(Settings::class)->get(Settings::SEARCH_FILE));
    }

    /** @param  array<string, mixed>  $answer */
    #[TestWith([403, ['error' => ['errors' => [['reason' => 'accessNotConfigured']]]], 'De Site Verification API staat uit in het project bij Google Cloud. Net aangezet? Wacht dan een paar minuten.'])]
    #[TestWith([200, ['token' => '../login'], 'Google gaf een fout (200). Probeer het later opnieuw.'])]
    #[TestWith([200, ['token' => 'google12.html'], 'Google kon https://aquatechservice.nl/google12.html niet controleren. Probeer het over een paar minuten opnieuw.'])]
    public function test_a_proof_that_fails_is_explained(int $status, array $answer, string $text): void
    {
        $this->connected('');
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => Http::response([]),
            '*/siteVerification/v1/token' => Http::response($answer, $status),
            '*/siteVerification/v1/webResource*' => Http::response(['error' => ['message' => 'The necessary verification token could not be found on your site.']], 400),
        ]);
        $this->post(self::CONNECT)->assertSessionHasErrors(['site' => $text]);
        $this->assertSame('', app(Settings::class)->get(Settings::SEARCH_SITE));
    }

    public function test_the_figures_come_after_the_page_and_are_kept(): void
    {
        Date::setTestNow('2026-12-29 12:00:00');
        $this->connected();
        $site = 'webmasters/v3/sites/'.rawurlencode(self::DOMAIN);
        $row = static fn (string $name, int $clicks, int $impressions, float $position): array => ['keys' => [$name], 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => 0.1, 'position' => $position];
        $this->fakeGoogle([
            "{$site}/searchAnalytics/query" => static fn (Request $request): array => match ($request['dimensions'] ?? null) {
                ['query'] => $request['endDate'] !== '2026-12-26' ? [] : ['rows' => [$row('beregening', 5, 80, 6.04)]],
                ['page'] => ['rows' => [
                    $row('https://www.aquatechservice.nl/contact', 1, 10, 4),
                    $row('https://aquatechservice.nl/', 3, 20, 2),
                    $row('https://aquatechservice.nl/Contact/', 4, 30, 8),
                    $row('https://winkel.aquatechservice.nl/', 9, 90, 1),
                    // Google shows an old address for a while after the page went to /beregening/.
                    $row("https://aquatechservice.nl/hvtberegening/'t%20harde", 1, 10, 6),
                    $row('https://aquatechservice.nl/beregening/t-harde', 1, 5, 6),
                ]],
                default => $request['endDate'] === '2026-12-26' ? ['rows' => [['clicks' => 12, 'impressions' => 340, 'position' => 7.26]]] : [],
            },
            "{$site}/sitemaps" => ['sitemap' => [['path' => 'https://aquatechservice.nl/sitemap.xml', 'lastDownloaded' => '2026-12-27T23:30:00.123456789Z', 'isPending' => false, 'errors' => '0', 'warnings' => '2']]],
        ]);

        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('SearchFiguresPage', false)->where('connected', true)->missing('report')
            ->loadDeferredProps(static fn (AssertableInertia $page) => $page
                ->where('report.from', '29-11-2026')->where('report.until', '26-12-2026')
                ->where('report.now', ['clicks' => 12, 'impressions' => 340, 'position' => 7.3])
                ->where('report.before.impressions', 0)
                ->where('report.queries.0.name', 'beregening')->where('report.queries.0.page', '/diensten/beregening-voor-tuin')->missing('report.searches')
                ->where('report.pages', [
                    ['name' => '/contact', 'clicks' => 5, 'impressions' => 40, 'position' => 7],
                    ['name' => '/', 'clicks' => 3, 'impressions' => 20, 'position' => 2],
                    ['name' => '/beregening/t-harde', 'clicks' => 2, 'impressions' => 15, 'position' => 6],
                ])
                ->where('report.sitemaps.0.read', '28-12-2026')->where('report.sitemaps.0.warnings', 2)));
        // The period before ends the day before this one starts.
        Http::assertSent(static fn (Request $request): bool => ($request['startDate'] ?? null) === '2026-11-01' && $request['endDate'] === '2026-11-28');
        Http::assertSentCount(8);

        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->loadDeferredProps(static fn (AssertableInertia $page) => $page->has('report.now')));
        Http::assertSentCount(8);
    }

    /** @param  array<string, mixed>  $error */
    #[TestWith([403, ['details' => [['reason' => 'SERVICE_DISABLED']]], 'API staat uit'])]
    #[TestWith([403, ['errors' => [['reason' => 'forbidden']]], 'mag dit niet zien'])]
    #[TestWith([429, [], 'even geen vragen'])]
    #[TestWith([500, [], 'fout (500)'])]
    public function test_a_refusal_is_explained_and_not_kept(int $status, array $error, string $text): void
    {
        $this->connected();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => Http::response(['error' => $error], $status),
        ]);
        foreach ([8, 16] as $sent) {
            $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->loadDeferredProps(
                static fn (AssertableInertia $page) => $page->where('report.error', static fn (string $message): bool => str_contains($message, $text)),
            ));
            Http::assertSentCount($sent);
        }
    }

    public function test_the_index_is_asked_in_groups_until_every_page_has_an_answer(): void
    {
        $this->connected();
        /** @var list<string> $asked */
        $asked = [];
        $this->fakeGoogle(['v1/urlInspection/index:inspect' => static function (Request $request) use (&$asked): array {
            $asked[] = $url = self::text($request['inspectionUrl']);

            return ['inspectionResult' => ['indexStatusResult' => $url === 'https://aquatechservice.nl/contact'
                ? ['verdict' => 'NEUTRAL', 'coverageState' => 'Gecrawld, momenteel niet geïndexeerd']
                : ['verdict' => 'PASS', 'coverageState' => 'Ingediend en geïndexeerd', 'lastCrawlTime' => '2026-12-01T10:00:00Z']]];
        }]);
        $total = count(app(SearchPages::class)->all());
        $this->assertGreaterThan(100, $total);

        $this->post(FiguresController::PATH.'/indexering')->assertExactJson(['left' => $total - 10]);
        for ($left = $total - 10; $left > 0; $left -= 10) {
            $this->post(FiguresController::PATH.'/indexering')->assertExactJson(['left' => max(0, $left - 10)]);
        }

        $this->assertCount($total, array_unique($asked));
        $this->assertContains('https://aquatechservice.nl/', $asked);
        $this->assertContains('https://aquatechservice.nl/diensten/water-&-pomptechniek', $asked);
        foreach ($asked as $url) {
            $this->assertMatchesRegularExpression('/^[\x21-\x7e]+$/', $url);
        }
        // Pages that only redirect or need a login are no pages of Google.
        $this->assertSame([], array_intersect(['https://aquatechservice.nl/login', 'https://aquatechservice.nl/quotation'], $asked));
        $number = array_search('/contact', array_keys(app(SearchPages::class)->all()), true);
        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page
            ->where("pages.{$number}.index", ['indexed' => false, 'state' => 'Gecrawld, momenteel niet geïndexeerd', 'crawled' => null]));

        // Everything is fresh now.
        $this->post(FiguresController::PATH.'/indexering')->assertExactJson(['left' => 0]);
        $this->assertCount($total, $asked);
    }

    public function test_one_page_without_an_answer_does_not_stop_the_others(): void
    {
        $this->connected();
        $total = count(app(SearchPages::class)->all());
        $number = 0;
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => static function () use (&$number) {
                return $number++ === 0 ? Http::response([], 500) : Http::response(['inspectionResult' => []]);
            },
        ]);
        $this->post(FiguresController::PATH.'/indexering')->assertExactJson(['left' => $total - 9]);
    }

    public function test_the_background_submits_the_sitemap_once_and_asks_for_every_page(): void
    {
        config(['app.url' => 'https://aquatechservice.nl']);
        $this->connected();
        $sitemap = 'webmasters/v3/sites/'.rawurlencode(self::DOMAIN).'/sitemaps/'.rawurlencode('https://aquatechservice.nl/sitemap.xml');
        $submitted = $asked = 0;
        $this->fakeGoogle([
            $sitemap => static function (Request $request) use (&$submitted): array {
                self::assertSame(['PUT', ''], [$request->method(), $request->body()]);
                $submitted++;

                return [];
            },
            'v1/urlInspection/index:inspect' => static function () use (&$asked): array {
                $asked++;

                return ['inspectionResult' => ['indexStatusResult' => ['verdict' => 'PASS']]];
            },
        ]);
        $total = count(app(SearchPages::class)->all());

        $this->assertSame(0, Artisan::call('search-console:bijwerken'));
        $this->assertSame([1, $total], [$submitted, $asked]);
        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('site', self::DOMAIN)->whereType('checked', 'string'));

        $this->assertSame(0, Artisan::call('search-console:bijwerken'));
        $this->assertSame([1, $total], [$submitted, $asked]);

        // Another list of pages.
        Cache::forever('search-console.sitemap', 'old');
        $this->assertSame(0, Artisan::call('search-console:bijwerken'));
        $this->assertSame([2, $total], [$submitted, $asked]);
    }

    public function test_a_refused_sitemap_does_not_stop_the_index(): void
    {
        config(['app.url' => 'https://aquatechservice.nl']);
        $this->connected();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'webmasters/*' => Http::response([], 403),
            self::API.'v1/*' => Http::response(['inspectionResult' => []]),
        ]);
        $this->assertSame(1, Artisan::call('search-console:bijwerken'));
        $this->assertNull(Cache::get('search-console.sitemap'));
        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->whereType('checked', 'string'));
    }

    #[TestWith(['https://test.example', self::DOMAIN])]
    #[TestWith(['https://aquatechservice.nl', ''])]
    public function test_the_background_does_nothing_on_a_test_site_or_without_a_connection(string $url, string $site): void
    {
        config(['app.url' => $url]);
        $this->connected($site);
        $this->assertSame(0, Artisan::call('search-console:bijwerken'));
        Http::assertNothingSent();
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private function connected(string $site = self::DOMAIN): void
    {
        app(Settings::class)->save([Settings::SEARCH_EMAIL => self::EMAIL, Settings::SEARCH_KEY => self::$key, Settings::SEARCH_SITE => $site]);
    }

    /** @param  array<string, mixed>  $content
     * @return TestResponse<Response>
     */
    private function upload(array $content): TestResponse
    {
        return $this->post(ConnectionController::PATH, ['key' => UploadedFile::fake()->createWithContent('sleutel.json', json_encode($content, JSON_THROW_ON_ERROR))]);
    }

    /** @param  array<string, array<mixed>|\Closure(Request): array<mixed>>  $answers  By the path after the host */
    private function fakeGoogle(array $answers): void
    {
        Http::fake(static function (Request $request) use ($answers) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'token']);
            }
            $answer = $answers[substr($request->url(), strlen(self::API))] ?? null;
            self::assertNotNull($answer, $request->url());
            self::assertSame(['Bearer token'], $request->header('Authorization'));

            return Http::response(is_array($answer) ? $answer : $answer($request));
        });
    }
}
