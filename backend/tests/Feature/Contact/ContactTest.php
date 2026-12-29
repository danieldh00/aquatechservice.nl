<?php

namespace Tests\Feature\Contact;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use App\Domains\Site\DatabasePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ContactTest extends TestCase
{
    use RefreshDatabase;

    private const string ADDRESS = '/contact/vraag/indienen';

    private const array FORM = [
        'first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'phone' => '', 'address' => '',
        'message' => "Eerste regel\n<b>tweede</b>", 'my_name' => '',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_a_request_is_kept_and_mailed_to_the_company_and_the_visitor(): void
    {
        $this->connect();
        $this->graph(202);
        config(['app.url' => 'https://site.example']);

        $this->postJson('http://other.example/'.ltrim(self::ADDRESS, '/'), [...self::FORM, 'photo' => $this->photo()])->assertOk()
            ->assertExactJson(['redirect' => '/'.DatabasePages::THANKS]);

        $request = ContactRequest::query()->sole();
        $this->assertNotNull($request->mailed_at);
        $this->assertNull($request->mail_error);
        Storage::disk('local')->assertExists((string) $request->photo);

        $mails = Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail'))
            ->map(static fn (array $pair): mixed => $pair[0]['message'])->values();
        $this->assertCount(2, $mails);
        $this->assertSame(['een@example.com', 'twee@example.com'], data_get($mails, '0.toRecipients.*.emailAddress.address'));
        $this->assertSame('bezoeker@example.com', data_get($mails, '0.replyTo.0.emailAddress.address'));
        $this->assertSame('foto.png', data_get($mails, '0.attachments.0.name'));
        $body = data_get($mails, '0.body.content');
        $this->assertIsString($body);
        $this->assertStringContainsString('&lt;b&gt;tweede&lt;/b&gt;', $body);
        $this->assertStringContainsString("https://site.example/contact/edit/{$request->id}", $body);
        $this->assertSame(['bezoeker@example.com'], data_get($mails, '1.toRecipients.*.emailAddress.address'));
        $this->assertStringNotContainsString('/contact/edit/', (string) json_encode(data_get($mails, '1.body.content'), JSON_UNESCAPED_SLASHES));
    }

    public function test_a_request_is_not_lost_when_the_mail_fails(): void
    {
        $this->connect();
        $this->graph(403);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();

        $request = ContactRequest::query()->sole();
        $this->assertNull($request->mailed_at);
        $this->assertStringContainsString('Mail.Send', (string) $request->mail_error);
        $this->assertStringContainsString('ErrorAccessDenied', (string) $request->mail_error);
    }

    public function test_without_a_connection_the_request_is_kept(): void
    {
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->assertNotNull(ContactRequest::query()->sole()->mail_error);
        Http::assertNothingSent();
    }

    public function test_mailing_again_from_the_cms(): void
    {
        $request = ContactRequest::query()->create([...array_diff_key(self::FORM, ['my_name' => '']), 'mail_error' => 'Fout']);
        $this->connect();
        $this->graph(202);
        $this->actingAs($this->user())->post("/contact/mail/{$request->id}")->assertSessionHas('status');
        $this->assertNull($request->refresh()->mail_error);

        // The visitor has the copy by now.
        $this->post("/contact/mail/{$request->id}");
        $copies = Http::recorded(static fn (Request $sent): bool => str_contains($sent->body(), '"toRecipients":[{"emailAddress":{"address":"bezoeker@example.com"'));
        $this->assertCount(1, $copies);
    }

    public function test_what_is_missing_or_wrong_is_told(): void
    {
        $this->postJson(self::ADDRESS, ['email' => 'bezoeker@example', 'photo' => $this->file('x.jpg', '<?php echo 1;')])->assertStatus(422)
            ->assertJsonPath('errors.first_name.0', 'Voornaam is verplicht.')
            ->assertJsonStructure(['errors' => ['last_name', 'email', 'message', 'photo']]);
        $this->post(self::ADDRESS, [])->assertRedirect('/contact');
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_programs_and_repeating_are_stopped(): void
    {
        $this->postJson(self::ADDRESS, [...self::FORM, 'my_name' => 'x'])->assertOk();
        $this->assertSame(0, ContactRequest::query()->count());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        }
        $this->postJson(self::ADDRESS, self::FORM)->assertStatus(429)->assertJsonStructure(['errors' => ['form']]);
        $this->assertSame(5, ContactRequest::query()->count());
    }

    public function test_the_photo_is_only_for_the_cms_and_goes_with_the_request(): void
    {
        $this->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertOk();
        $request = ContactRequest::query()->sole();
        foreach (["/contact/photo/{$request->id}", '/contact/index', "/contact/edit/{$request->id}"] as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        $this->actingAs($this->user());
        $this->get("/contact/photo/{$request->id}")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/contact/index')->assertInertia(static fn (AssertableInertia $page) => $page->where('rows.0.cells.name', 'Test Bezoeker')->where('createPath', null));
        $this->delete("/contact/{$request->id}/destroy")->assertRedirect('/contact/index');
        Storage::disk('local')->assertMissing((string) $request->photo);
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_the_settings_do_not_touch_the_connection(): void
    {
        $this->actingAs($this->user());
        $settings = app(Settings::class);
        $settings->save([Settings::CLIENT_SECRET => 'heel-geheim', Settings::CLIENT_ID => 'client', Settings::SENDER => 'info@example.com']);
        $values = [Settings::RECIPIENTS => "een@example.com\ntwee@example.com", Settings::ANALYTICS_ID => '', Settings::SEND_COPY => ''];
        $this->post('/instellingen', [...$values, Settings::CLIENT_SECRET => 'anders', Settings::CLIENT_ID => 'anders', Settings::SENDER => 'anders@example.com'])->assertSessionHasNoErrors();

        $this->assertSame(['heel-geheim', 'client', 'info@example.com'], [$settings->get(Settings::CLIENT_SECRET), $settings->get(Settings::CLIENT_ID), $settings->get(Settings::SENDER)]);
        $this->assertSame('', $settings->get(Settings::SEND_COPY));
        $this->assertSame(['een@example.com', 'twee@example.com'], $settings->recipients());
        $this->assertStringNotContainsString('heel-geheim', Setting::query()->findOrFail(Settings::CLIENT_SECRET)->value);
        $this->get('/instellingen')->assertOk()->assertDontSee('heel-geheim')
            ->assertSee('"name":"contact_recipients', false)->assertDontSee('"name":"graph_', false);

        $this->post('/instellingen', [...$values, Settings::RECIPIENTS => 'geen-adres', Settings::ANALYTICS_ID => "G-1');"])
            ->assertSessionHasErrors([Settings::RECIPIENTS, Settings::ANALYTICS_ID]);
    }

    public function test_the_test_mail_shows_the_answer(): void
    {
        $this->actingAs($this->user())->post('/instellingen/testmail', ['to' => 'ik@example.com'])->assertSessionHasErrors('to');
        $this->connect();
        $this->graph(202);
        $this->post('/instellingen/testmail', ['to' => 'ik@example.com'])->assertSessionHasNoErrors()->assertSessionHas('status');
    }

    private function connect(): void
    {
        app(Settings::class)->save([
            Settings::RECIPIENTS => 'een@example.com, twee@example.com', Settings::SENDER => 'info@example.com',
            Settings::TENANT_ID => 'tenant', Settings::CLIENT_ID => 'client', Settings::CLIENT_SECRET => 'secret',
        ]);
    }

    private function graph(int $status): void
    {
        Http::fake([
            'https://login.microsoftonline.com/tenant/oauth2/v2.0/token' => Http::response(['access_token' => 'token', 'expires_in' => 3599]),
            'https://graph.microsoft.com/v1.0/users/info%40example.com/sendMail' => Http::response($status === 202 ? '' : ['error' => ['code' => 'ErrorAccessDenied']], $status),
        ]);
    }

    private function user(): User
    {
        return User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
    }

    private function photo(): UploadedFile
    {
        return $this->file('tuin.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
