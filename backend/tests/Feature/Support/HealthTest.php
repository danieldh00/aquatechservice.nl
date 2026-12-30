<?php

namespace Tests\Feature\Support;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class HealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
    }

    public function test_everything_works(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        $this->getJson('/health')->assertOk()->assertExactJson(['status' => 'ok', 'problems' => []])
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Set-Cookie');
        $this->call('HEAD', '/health')->assertOk();
    }

    public function test_the_renderer_is_down(): void
    {
        Http::fake(['*/health' => Http::failedConnection()]);
        $this->getJson('/health')->assertStatus(503)->assertExactJson(['status' => 'storing', 'problems' => ['pagina-opbouw']]);
    }

    public function test_the_database_is_down(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        config(['database.connections.gone' => [...config()->array('database.connections.pgsql'), 'port' => '1']]);
        DB::setDefaultConnection('gone');
        try {
            $this->getJson('/health')->assertStatus(503)->assertExactJson(['status' => 'storing', 'problems' => ['database']]);
        } finally {
            DB::setDefaultConnection('pgsql');
        }
    }

    public function test_many_questions_do_the_work_once(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        for ($i = 0; $i < 50; $i++) {
            $this->getJson('/health')->assertOk();
        }
        Http::assertSentCount(1);
        $this->travel(11)->seconds();
        // Somebody else is finding out: the last answer, without waiting.
        $lock = Cache::lock('health', 60);
        $lock->get();
        Cache::put('health', ['at' => time() - 11, 'problems' => []], 60);
        $this->getJson('/health')->assertOk();
        Cache::forget('health');
        $this->getJson('/health')->assertStatus(503)->assertJsonPath('problems', ['controle']);
        Http::assertSentCount(1);
    }

    public function test_the_rounds_and_the_back_up_must_be_recent(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'OK'])]);
        $storage = sys_get_temp_dir().'/health-'.bin2hex(random_bytes(6));
        File::makeDirectory("{$storage}/framework", recursive: true);
        File::makeDirectory("{$storage}/status");
        $this->app->useStoragePath($storage);
        config(['site.update_path' => $storage]);
        $ask = function (int $minutes, mixed $backUp): mixed {
            touch(storage_path('framework/background-round'), time() - $minutes * 60);
            File::put(config()->string('site.update_path').'/status/backup.json', is_string($backUp) ? $backUp : (string) json_encode($backUp));
            Cache::forget('health');

            return $this->getJson('/health')->json('problems');
        };
        $ago = static fn (int $hours): string => now()->subHours($hours)->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $this->assertSame([], $ask(16, ['nightlyAt' => $ago(20), 'failedAt' => '', 'offsiteAt' => '']));
            $this->assertSame(['achtergrondtaken'], $ask(61, ['nightlyAt' => $ago(20), 'offsiteAt' => $ago(27)]));
            $this->assertSame(['back-up'], $ask(1, ['nightlyAt' => $ago(29), 'offsiteAt' => '']));
            // The night failed: told at once, although the back-up of the night before is not old yet.
            $this->assertSame(['back-up'], $ask(1, ['nightlyAt' => $ago(24), 'failedAt' => $ago(0), 'offsiteAt' => $ago(20)]));
            $this->assertSame(['back-up-kopie'], $ask(1, ['nightlyAt' => $ago(1), 'failedAt' => '', 'offsiteAt' => $ago(29)]));
            $this->assertSame(['back-up', 'back-up-kopie'], $ask(1, ['nightlyAt' => $ago(29), 'offsiteAt' => $ago(29)]));
            $this->assertSame(['back-up', 'back-up-kopie'], $ask(1, ['nightlyAt' => 'gisteren of zo', 'offsiteAt' => ['x']]));
            $this->assertSame(['back-up'], $ask(1, ['nightlyAt' => '', 'offsiteAt' => '']));
            $this->assertSame(['back-up'], $ask(1, 'half a fi'));
        } finally {
            File::deleteDirectory($storage);
        }
    }

    public function test_a_renderer_that_does_not_answer_is_logged_and_left_alone_for_a_moment(): void
    {
        $log = Log::spy();
        Http::fake(['*/render' => Http::failedConnection('timed out')]);
        for ($i = 0; $i < 5; $i++) {
            $this->get('/contact')->assertOk()->assertHeader('X-Page-Cache', 'miss');
        }
        $this->assertCount(1, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/render')));
        $log->shouldHaveReceived('error')->once()->with('A page was not rendered on the server.', ['page' => 'ContactPage', 'type' => 'connection', 'error' => 'timed out']);

        $this->travel(11)->seconds();
        $this->get('/contact')->assertOk();
        $this->assertCount(2, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/render')));
    }

    /** One broken page says nothing about the others. */
    public function test_a_page_with_an_error_does_not_stop_the_renderer(): void
    {
        Http::fake(['*/render' => Http::response(['error' => 'x is not defined', 'type' => 'render'], 500)]);
        $this->get('/contact')->assertOk();
        $this->get('/contact')->assertOk();
        $this->assertCount(2, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/render')));
    }

    public function test_the_log_of_a_database_error_has_nothing_that_somebody_filled_in(): void
    {
        try {
            DB::table('contact_requests')->insert(['unknown' => 'Geheime Naam']);
            $this->fail();
        } catch (QueryException $failed) {
            $this->assertStringNotContainsString('Geheime Naam', $failed->getMessage());
        }
    }
}
