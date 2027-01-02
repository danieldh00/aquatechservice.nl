<?php

namespace Tests\Feature\Monitor;

use App\Domains\Cms\User;
use App\Domains\Monitor\MonitorToken;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/** What the status monitor of the owner gets (contract 1, the same as that of the Aquatech Hub). */
final class MonitorTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/monitor-'.bin2hex(random_bytes(6));
        File::makeDirectory("{$this->storage}/framework/views", recursive: true);
        File::makeDirectory("{$this->storage}/status");
        $this->app->useStoragePath($this->storage);
        config(['inertia.ssr.enabled' => true, 'site.update_path' => $this->storage, 'logging.default' => 'null']);
        Http::preventStrayRequests();
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_the_monitor_gets_every_part_and_the_version(): void
    {
        File::put("{$this->storage}/status/status.json", '{"current":{"number":"1.0.52"}}');
        $this->withToken($this->token())->get('/health')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Set-Cookie')
            ->assertExactJson(['contract' => 1, 'status' => 'ok', 'version' => '1.0.52', 'checks' => array_map(
                static fn (string $name): array => ['name' => $name, 'status' => 'ok'],
                ['database', 'pagina-opbouw', 'mail', 'hub', 'achtergrondtaken', 'back-up', 'back-up-kopie', 'schijf'],
            )]);
    }

    public function test_a_part_that_does_not_work_is_degraded_and_the_database_is_down(): void
    {
        $token = $this->token();
        touch("{$this->storage}/framework/background-round", time() - 7200);
        $this->withToken($token)->get('/health')->assertOk()->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.4', ['name' => 'achtergrondtaken', 'status' => 'degraded', 'detail' => 'De achtergrondtaken lopen niet meer.']);

        config(['database.connections.gone' => [...config()->array('database.connections.pgsql'), 'port' => '1']]);
        DB::setDefaultConnection('gone');
        try {
            $answer = $this->withToken($token)->get('/health')->assertOk()->assertJsonPath('status', 'down')->assertJsonPath('checks.0.status', 'down');
            // Nobody knows whether mails or requests are waiting.
            $names = array_column((array) $answer->json('checks'), 'name');
            $this->assertNotContains('mail', $names);
            $this->assertNotContains('hub', $names);
            $this->withToken($token)->get('/health/logs?min_level=error')->assertOk()->assertJsonPath('entries.0.context.exception', 'QueryException');
        } finally {
            DB::setDefaultConnection('pgsql');
        }
    }

    public function test_a_night_that_failed_and_a_copy_that_did_not_come_are_told_apart(): void
    {
        $token = $this->token();
        File::put("{$this->storage}/status/backup.json", (string) json_encode([
            'nightlyAt' => now()->subDay()->toIso8601ZuluString(), 'failedAt' => now()->toIso8601ZuluString(), 'offsiteAt' => now()->subHours(29)->toIso8601ZuluString(),
        ]));
        $this->withToken($token)->get('/health')->assertOk()->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.5', ['name' => 'back-up', 'status' => 'degraded', 'detail' => 'De back-up van de afgelopen nacht is mislukt of niet gemaakt.'])
            ->assertJsonPath('checks.6', ['name' => 'back-up-kopie', 'status' => 'degraded', 'detail' => 'De kopie van de back-ups buiten de server is de afgelopen nacht niet aangekomen.']);
    }

    public function test_only_the_right_token_gets_an_answer(): void
    {
        foreach (['/health', '/health/logs'] as $address) {
            // Also while there is no token at all.
            $this->withToken('')->get($address)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertContent('');
        }
        $old = $this->token();
        $new = $this->token();
        foreach (['', $old, substr($new, 1), hash('sha256', $new)] as $wrong) {
            $this->withToken($wrong)->get('/health/logs')->assertUnauthorized()->assertContent('');
        }
        $this->withToken($new)->get('/health/logs')->assertOk();
        $this->flushHeaders()->get('/health/logs')->assertUnauthorized();
        // The short answer stays there for everybody.
        $this->get('/health')->assertExactJson(['status' => 'ok', 'problems' => []]);
        $this->assertStringNotContainsString($new, implode('', array_map(static fn ($file): string => $file->getContents(), File::allFiles($this->storage))));

        app(MonitorToken::class)->remove();
        $this->withToken($new)->get('/health')->assertUnauthorized();
    }

    public function test_guessing_does_not_keep_the_monitor_out(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 70; $i++) {
            $last = $this->withToken("guess{$i}")->get('/health/logs')->status();
        }
        $this->assertSame(429, $last);
        $this->withToken($token)->get('/health/logs')->assertOk();
        for ($i = 0; $i < 60; $i++) {
            $last = $this->withToken($token)->get('/health/logs')->status();
        }
        $this->assertSame(429, $last);
    }

    public function test_an_error_that_keeps_coming_back_becomes_critical_once(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 4; $i++) {
            Log::error("Request {$i} failed.");
        }
        Log::warning('Not urgent.');
        $this->withToken($token)->get('/health/logs')->assertExactJson(['contract' => 1, 'entries' => [], 'next_cursor' => null]);
        for ($i = 4; $i < 50; $i++) {
            Log::error("Request {$i} failed.");
        }
        $answer = $this->withToken($token)->get('/health/logs')->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.level', 'critical')->assertJsonPath('entries.0.message', '5 times in 10 minutes: Request 4 failed.')
            ->assertJsonPath('entries.0.context', ['count' => 5, 'window_minutes' => 10]);
        $cursor = $answer->json('next_cursor');
        $this->assertIsString($cursor);
        $this->assertSame($answer->json('entries.0.id'), $cursor);
        $this->withToken($token)->get("/health/logs?cursor={$cursor}")->assertExactJson(['contract' => 1, 'entries' => [], 'next_cursor' => $cursor]);

        $this->travel(11)->minutes();
        for ($i = 0; $i < 5; $i++) {
            Log::error("Request {$i} failed.");
        }
        $again = $this->withToken($token)->get("/health/logs?cursor={$cursor}")->assertJsonCount(1, 'entries');
        $this->assertSame($answer->json('entries.0.fingerprint'), $again->json('entries.0.fingerprint'));
        $since = urlencode(now()->subMinute()->toIso8601String());
        $this->withToken($token)->get("/health/logs?min_level=error&since_time={$since}&limit=2")->assertJsonCount(2, 'entries')->assertJsonPath('entries.0.level', 'error');
    }

    public function test_endless_errors_do_not_fill_the_disk_or_push_out_what_is_critical(): void
    {
        $token = $this->token();
        Log::critical('This one matters.');
        for ($i = 0; $i < 400; $i++) {
            Log::error(str_repeat(chr(97 + $i % 26), 1 + $i % 40).str_repeat(' long', 300).chr(97 + intdiv($i, 26)));
        }
        $this->assertLessThan(200_000, filesize("{$this->storage}/app/private/monitor/urgent.json"));
        $this->withToken($token)->get('/health/logs')->assertJsonPath('entries.0.message', 'This one matters.');
        $this->withToken($token)->get('/health/logs?min_level=error')->assertJsonCount(100, 'entries');
    }

    public function test_nothing_private_leaves_with_an_error(): void
    {
        $token = $this->token();
        Log::error('Jan jan@example.com of 06-12345678 at https://intern.example/x?key=1, Could not resolve host: ssr-abc, 10.0.0.5, /var/www/html/a.php, '.str_repeat('a1', 20)."\xff");
        try {
            DB::table('settings')->insert(['name' => null, 'value' => 'Geheime Naam']);
        } catch (QueryException $failed) {
            report($failed);
        }
        report(new RuntimeException('Broken in '.base_path('app/X.php')));
        $entries = $this->withToken($token)->get('/health/logs?min_level=error')->assertOk()->json('entries');
        $this->assertSame([
            'Jan *** of *** at *** Could not resolve host: *** ***, *** ***?',
            'Database error 23502',
            'Broken in app/X.php',
        ], array_column((array) $entries, 'message'));
    }

    public function test_wrong_questions_and_a_broken_file_do_no_harm(): void
    {
        $token = $this->token();
        foreach (['min_level=debug', 'min_level[]=error', 'cursor=x', 'cursor=-1', 'cursor[]=1', 'since_time=x', 'limit=0', 'limit=101'] as $wrong) {
            $this->withToken($token)->get("/health/logs?{$wrong}")->assertUnprocessable();
        }
        File::put("{$this->storage}/app/private/monitor/urgent.json", '[{"id":"1","lev');
        $this->withToken($token)->get('/health/logs')->assertOk()->assertJsonPath('entries', []);
        Log::critical('After that.');
        // The numbers go on rising, so a monitor with an old cursor sees it.
        $this->withToken($token)->get('/health/logs?cursor='.(now()->getTimestampMs() - 5000))->assertJsonPath('entries.0.message', 'After that.');
    }

    public function test_the_screen_makes_replaces_and_removes_the_token(): void
    {
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
        $this->get('/instellingen/statusmonitor')->assertInertia(static fn (AssertableInertia $page) => $page->component('MonitorPage', false)
            ->where('exists', false)->where('address', config()->string('app.url').'/health'));
        $token = $this->postJson('/instellingen/statusmonitor')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('token');
        $this->assertIsString($token);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $page = $this->get('/instellingen/statusmonitor')->assertInertia(static fn (AssertableInertia $page) => $page->where('exists', true));
        $page->assertDontSee($token);
        $this->withToken($token)->get('/health')->assertJsonPath('contract', 1);
        $this->delete('/instellingen/statusmonitor')->assertRedirect();
        $this->assertFalse(app(MonitorToken::class)->exists());
    }

    private function token(): string
    {
        return app(MonitorToken::class)->make();
    }
}
