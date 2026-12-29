<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class UpdatesTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/updates-'.bin2hex(random_bytes(6));
        File::makeDirectory("{$this->path}/status", recursive: true);
        File::makeDirectory("{$this->path}/request");
        File::put("{$this->path}/status/status.json", '{"current":{"commit":"abc"},"changes":[]}');
        config(['site.update_path' => $this->path]);
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);
        parent::tearDown();
    }

    public function test_the_screen_shows_what_the_server_wrote(): void
    {
        $this->get('/updates')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->component('UpdatesPage', false)
            ->where('state.available', true)->where('state.version.current.commit', 'abc')->where('state.run', null));

        File::put("{$this->path}/status/run.json", '{"kind":"update","state":"running","step":"build"}');
        $this->get('/updates/status')->assertOk()->assertJsonPath('run.step', 'build')->assertJsonPath('requested', null);
    }

    public function test_a_button_leaves_an_empty_file_for_the_server(): void
    {
        $this->postJson('/updates', ['action' => 'check'])->assertOk()->assertJsonPath('requested', 'check');
        $this->postJson('/updates', ['action' => 'update'])->assertOk()->assertJsonPath('requested', 'update');
        $this->assertSame('', File::get("{$this->path}/request/update"));

        $this->postJson('/updates', ['action' => '../status/x'])->assertUnprocessable();
        $this->assertCount(2, File::files("{$this->path}/request"));
    }

    public function test_only_the_real_site_waits_for_the_night_until_somebody_chooses_a_time(): void
    {
        $shows = fn (string $window) => $this->get('/updates')->assertInertia(static fn (AssertableInertia $page) => $page->where('window', $window));
        config(['app.url' => 'https://test.example.com']);
        $shows('altijd');
        config(['app.url' => 'https://aquatechservice.nl']);
        $shows('02-05');

        $this->post('/updates/venster', ['window' => '23-04'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['name' => 'update_window', 'value' => '23-04']);
        $shows('23-04');
        foreach (['03-03', '24-05', '2-5', "02-05\n", "'; drop", ''] as $wrong) {
            $this->post('/updates/venster', ['window' => $wrong])->assertSessionHasErrors('window');
        }
        $shows('23-04');
    }

    public function test_without_the_folder_of_the_server_nothing_can_be_asked(): void
    {
        config(['site.update_path' => '']);
        $this->get('/updates')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('state.available', false));
        $this->postJson('/updates', ['action' => 'update'])->assertOk()->assertJsonStructure(['error']);

        config(['site.update_path' => $this->path]);
        File::put("{$this->path}/status/status.json", 'half a fi');
        $this->get('/updates/status')->assertOk()->assertJsonPath('version', null);
    }
}
