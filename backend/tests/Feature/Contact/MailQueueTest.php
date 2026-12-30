<?php

namespace Tests\Feature\Contact;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Contact\MailQueue;
use App\Domains\Settings\Settings;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class MailQueueTest extends TestCase
{
    use RefreshDatabase;

    private const array FORM = ['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo'];

    /** What Microsoft answers now. */
    private int $status = 503;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/*' => fn (): PromiseInterface => Http::response('', $this->status),
        ]);
        app(Settings::class)->save([
            Settings::RECIPIENTS => 'bedrijf@example.com', Settings::SENDER => 'info@example.com',
            Settings::TENANT_ID => 'tenant', Settings::CLIENT_ID => 'client', Settings::CLIENT_SECRET => 'secret',
        ]);
    }

    public function test_a_mail_that_failed_is_tried_again_until_it_works(): void
    {
        $request = $this->request();
        $this->mail();
        $this->assertSame(1, $this->sent());
        $this->assertNotNull($request->refresh()->mail_error);
        $this->mail();
        $this->assertSame(1, $this->sent());

        foreach ([5, 15, 60, 180, 360, 720, 1440, 1440] as $attempts => $minutes) {
            $this->travel($minutes * 60 - 1)->seconds();
            $this->mail();
            $this->assertSame($attempts + 1, $this->sent());
            $this->travel(1)->seconds();
            $this->mail();
            $this->assertSame($attempts + 2, $this->sent());
        }

        $this->status = 202;
        $this->travel(1)->days();
        $this->mail();
        $request->refresh();
        $this->assertNull($request->mail_error);
        $this->assertNull($request->mail_due_at);
        $this->assertNotNull($request->mailed_at);
        // With the confirmation; and after that nothing any more.
        $this->assertSame(11, $this->sent());
        $this->travel(3)->days();
        $this->mail();
        $this->assertSame(11, $this->sent());
    }

    public function test_it_stops_after_two_weeks_and_the_dashboard_keeps_showing_it(): void
    {
        $this->request();
        $this->mail();
        $this->travel(15)->days();
        $this->mail();
        $this->assertSame(1, $this->sent());
        $this->assertSame(1, MailQueue::notSent()->count());
        $this->assertFalse(app(MailQueue::class)->isStuck());
    }

    /** The server stops, or PHP runs out of memory, while mailing. */
    public function test_a_request_is_not_lost_when_mailing_is_cut_off(): void
    {
        $request = $this->request();
        $this->assertTrue(app(MailQueue::class)->take()?->is($request));
        $this->assertNull(app(MailQueue::class)->take());

        $this->status = 202;
        $this->travel(5)->minutes();
        $this->mail();
        $this->assertNotNull($request->refresh()->mailed_at);
    }

    public function test_one_request_that_fails_does_not_hold_the_others(): void
    {
        $bad = $this->request(['first_name' => 'Fout']);
        $good = $this->request();
        Http::swap(new Factory);
        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/*' => static fn (Request $sent) => Http::response('', str_contains($sent->body(), 'Fout') ? 400 : 202),
        ]);
        $this->mail();
        $this->assertNotNull($bad->refresh()->mail_error);
        $this->assertNotNull($good->refresh()->mailed_at);
    }

    public function test_what_must_not_be_mailed_is_left_alone(): void
    {
        $this->status = 202;
        // Taken in by a release that mails it itself, imported, and in the archive.
        ContactRequest::query()->create(self::FORM);
        ContactRequest::query()->create([...self::FORM, 'old_id' => 5]);
        $archived = $this->request();
        $archived->delete();
        $this->mail();
        Http::assertNothingSent();

        $archived->restore();
        $this->mail();
        $this->assertSame(2, $this->sent());
    }

    public function test_after_repairing_the_settings_the_waiting_mails_go_at_once(): void
    {
        $request = $this->request();
        $this->mail();
        $this->status = 202;
        $this->actingAs($this->user())->post('/instellingen', [Settings::RECIPIENTS => 'bedrijf@example.com'])->assertSessionHasNoErrors();
        $this->mail();
        $this->assertNotNull($request->refresh()->mailed_at);
    }

    public function test_there_must_be_a_recipient(): void
    {
        $this->actingAs($this->user());
        foreach (['', ' ; , '] as $empty) {
            $this->post('/instellingen', [Settings::RECIPIENTS => $empty])->assertSessionHasErrors(Settings::RECIPIENTS);
        }
        $this->assertSame(['bedrijf@example.com'], app(Settings::class)->recipients());
    }

    public function test_sending_by_hand_takes_it_out_of_the_queue(): void
    {
        $request = $this->request();
        $this->status = 202;
        $this->actingAs($this->user())->post("/contact/mail/{$request->id}")->assertSessionHas('status');
        $this->mail();
        $this->assertSame(2, $this->sent());
    }

    public function test_the_screens_and_the_monitor_tell_it(): void
    {
        $this->actingAs($this->user());
        $request = $this->request();
        $dashboard = fn (int $failed, ?string $warning) => $this->get('/dashboard')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('failedMails', $failed)->where('mailWarning', $warning === null ? null : static fn (mixed $shown): bool => is_string($text = data_get($shown, 'text')) && str_contains($text, $warning)));
        $health = function (): mixed {
            Cache::forget('health');

            return $this->getJson('/health')->json('problems');
        };

        $dashboard(0, null);
        $this->assertSame([], $health());
        // The background does not run.
        $this->travel(11)->minutes();
        $dashboard(1, null);
        $this->mail();
        $this->get("/contact/edit/{$request->id}")->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('contact.error', static fn (string $error): bool => str_contains($error, 'Volgende poging: ')));
        $this->travel(50)->minutes();
        $this->assertSame(['mail'], $health());
        $this->status = 202;
        $this->mail();
        $this->assertSame([], $health());

        // A connection that is there but may not mail is told until a mail goes out again; a short failure is not.
        foreach ([[503, null], [403, 'weigert de mail'], [503, 'weigert de mail'], [202, null]] as [$this->status, $warning]) {
            $this->post('/instellingen/testmail', ['to' => 'test@example.com'])->assertRedirect();
            $dashboard(0, $warning);
            $this->get('/instellingen/microsoft')->assertInertia(static fn (AssertableInertia $page) => $page->where('connection.refused', static fn (string $text): bool => ($text === '') === ($warning === null)));
        }

        $settings = app(Settings::class);
        $settings->save([Settings::CLIENT_SECRET_UNTIL => now()->addDays(40)->toDateString()]);
        $dashboard(0, null);
        $settings->save([Settings::CLIENT_SECRET_UNTIL => now()->addDays(10)->toDateString()]);
        $dashboard(0, 'verloopt op');
        $settings->save([Settings::CLIENT_SECRET_UNTIL => now()->subDays(2)->toDateString()]);
        $dashboard(0, 'is verlopen op');
        $settings->save([Settings::CLIENT_SECRET_UNTIL => 'geen datum']);
        $dashboard(0, null);
        $settings->save([Settings::RECIPIENTS => '']);
        $dashboard(0, 'geen ontvanger');
        $settings->save([Settings::CLIENT_SECRET => '']);
        $dashboard(0, 'niet gekoppeld');
    }

    public function test_a_form_that_cannot_be_kept_leaves_no_photo(): void
    {
        Schema::table('contact_requests', static function (Blueprint $table): void {
            $table->dropColumn('message');
        });
        $photo = UploadedFile::fake()->createWithContent('tuin.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $this->postJson('/contact/vraag/indienen', [...self::FORM, 'photo' => $photo])->assertStatus(500);
        $this->assertSame([], Storage::disk('local')->allFiles('contact'));
    }

    /** @param  array<string, string>  $fields */
    private function request(array $fields = []): ContactRequest
    {
        return ContactRequest::query()->create([...self::FORM, 'mail_due_at' => now(), ...$fields])->refresh();
    }

    private function mail(): void
    {
        $this->artisan('aanvragen:mailen');
    }

    private function sent(): int
    {
        return Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail'))->count();
    }

    private function user(): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
    }
}
