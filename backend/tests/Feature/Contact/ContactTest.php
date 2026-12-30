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
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_a_request_is_kept_and_mailed_to_the_company_and_the_visitor(): void
    {
        $this->connect();
        $this->graph(202);

        $this->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertOk()
            ->assertExactJson(['redirect' => '/'.DatabasePages::THANKS]);
        Http::assertNothingSent();
        $this->artisan('aanvragen:mailen');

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
        // A reply from the company quotes this mail, so the visitor would see a link to the admin.
        $this->assertStringNotContainsString('/contact/edit/', $body);
        $this->assertStringNotContainsString('beheer', $body);
        $this->assertSame(['bezoeker@example.com'], data_get($mails, '1.toRecipients.*.emailAddress.address'));
        // Anyone can fill in that address, so the mail has nothing of the form.
        $confirmation = data_get($mails, '1.body.content');
        $this->assertIsString($confirmation);
        $this->assertStringContainsString('Bedankt voor uw aanvraag.', $confirmation);
        foreach (['Bezoeker', 'bezoeker@example.com', 'regel', 'tweede', '<table'] as $typed) {
            $this->assertStringNotContainsString($typed, $confirmation);
        }
    }

    public function test_there_is_a_limit_on_the_confirmations_of_an_hour(): void
    {
        $this->connect();
        $this->graph(202);
        for ($i = 1; $i <= 62; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->postJson(self::ADDRESS, self::FORM)->assertOk();
        }
        $this->artisan('aanvragen:mailen');
        // Each request to the company, and sixty confirmations.
        $this->assertCount(62 + 60, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail')));
        $this->assertSame(62, ContactRequest::query()->whereNotNull('mailed_at')->count());
    }

    public function test_without_a_text_there_is_no_confirmation(): void
    {
        $this->connect();
        app(Settings::class)->save([Settings::COPY_TEXT => '']);
        $this->graph(202);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->artisan('aanvragen:mailen');
        $this->assertCount(1, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail')));
    }

    public function test_a_saved_text_does_not_announce_the_form_any_more(): void
    {
        $settings = app(Settings::class);
        $settings->save([Settings::COPY_TEXT => 'Dank u wel. Hieronder ziet u wat u heeft ingevuld.']);
        $migration = require database_path('migrations/2026_12_29_000013_shorten_the_confirmation.php');
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
        $this->assertSame('Dank u wel.', Setting::query()->where('name', Settings::COPY_TEXT)->value('value'));
    }

    public function test_a_request_keeps_where_the_visitor_came_from(): void
    {
        foreach ([
            ['from' => 'www.google.com', 'ad' => '1', 'campaign' => ' Voorjaar 2027 '],
            ['from' => 'www.google.com', 'campaign' => 'zonder advertentie'],
            ['from' => '', 'ad' => '1', 'campaign' => '<script>'],
            [],
        ] as $origin) {
            $this->postJson(self::ADDRESS, [...self::FORM, ...$origin])->assertOk();
        }
        $this->assertSame(
            ['Advertentie, campagne Voorjaar 2027', 'Google', 'Advertentie', null],
            ContactRequest::query()->orderBy('id')->get()->map(static fn (ContactRequest $request): ?string => $request->origin())->all(),
        );
    }

    public function test_a_request_is_not_lost_when_the_mail_fails(): void
    {
        $this->connect();
        $this->graph(403);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->artisan('aanvragen:mailen');

        $request = ContactRequest::query()->sole();
        $this->assertNull($request->mailed_at);
        $this->assertStringContainsString('Mail.Send', (string) $request->mail_error);
        $this->assertStringContainsString('ErrorAccessDenied', (string) $request->mail_error);
    }

    public function test_without_a_connection_the_request_is_kept(): void
    {
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->artisan('aanvragen:mailen');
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

    public function test_an_ipv6_connection_counts_as_one_visitor(): void
    {
        $send = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address])->postJson(self::ADDRESS, self::FORM);
        for ($i = 1; $i <= 5; $i++) {
            $send("2001:db8:1:1::{$i}")->assertOk();
        }
        $send('2001:db8:1:1:ffff::6')->assertStatus(429);
        $send('2001:db8:1:2::1')->assertOk();
    }

    public function test_after_many_photos_the_form_still_works_without_one(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.200']);
        $this->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertStatus(429)->assertJsonStructure(['errors' => ['photo']]);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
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
        Storage::disk('local')->assertExists((string) $request->photo);
        $this->post('/archief/verwijderen', ['items' => ["inzending:{$request->id}"], 'own_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing((string) $request->photo);
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_requests_of_the_old_cms_are_imported_once_and_not_mailed(): void
    {
        $path = '/contact/importeren';
        $old = [...array_diff_key(self::FORM, ['my_name' => '']), 'old_id' => 57, 'sent_at' => ''];
        $this->postJson($path, $old)->assertUnauthorized();

        $this->actingAs($this->user());
        $new = ContactRequest::query()->create([...array_diff_key(self::FORM, ['my_name' => '']), 'first_name' => 'Nieuw']);
        $photo = ['old_id' => 58, 'sent_at' => '2026-02-06T12:59:56.000Z', 'photo' => $this->photo()];
        $this->postJson($path, [...$old, ...$photo])->assertExactJson(['added' => true]);
        $this->postJson($path, $old)->assertExactJson(['added' => true]);
        $this->postJson($path, [...$old, 'message' => 'Anders'])->assertExactJson(['added' => false]);
        $this->postJson($path, ['photo' => $this->file('x.jpg', '<?php echo 1;')])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['old_id', 'first_name', 'message', 'photo']]);

        $this->assertSame(3, ContactRequest::query()->count());
        Http::assertNothingSent();
        $dated = ContactRequest::query()->where('old_id', 58)->sole();
        $this->assertSame('2026-02-06 12:59:56', $dated->created_at?->toDateTimeString());
        Storage::disk('local')->assertExists((string) $dated->photo);
        $this->get('/contact/index')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('rows.0.id', $new->id)
            ->where('rows.1.cells.date', '06-02-2026 13:59')
            ->where('rows.2.cells.date', 'Onbekend')->where('rows.2.cells.mail', 'Geïmporteerd'));
        $this->get($path)->assertInertia(static fn (AssertableInertia $page) => $page->component('ContactImportPage', false)->where('known', [58, 57]));
    }

    public function test_several_requests_are_deleted_at_once_and_an_import_leaves_them_out(): void
    {
        $this->post('/contact/verwijderen', ['ids' => [1]])->assertRedirect('/login');
        $this->actingAs($this->user());
        $form = array_diff_key(self::FORM, ['my_name' => '']);
        $photo = (string) $this->photo()->store('contact', 'local');
        $old = ContactRequest::query()->create([...$form, 'old_id' => 57, 'photo' => $photo]);
        $ids = [$old->id];
        foreach (range(1, 51) as $number) {
            $ids[] = ContactRequest::query()->create([...$form, 'first_name' => "Test {$number}"])->id;
        }
        $keep = array_pop($ids);

        $this->post('/contact/verwijderen', ['ids' => []])->assertSessionHasErrors('ids');
        $this->post('/contact/verwijderen', ['ids' => ['x']])->assertSessionHasErrors('ids.0');
        $this->assertSame(52, ContactRequest::query()->count());

        // The second page no longer exists afterwards; the search and the message stay.
        $list = url('/contact/index?zoek=test&page=2');
        $this->from($list)->post('/contact/verwijderen', ['ids' => $ids])->assertRedirect($list)
            ->assertSessionHas('status', '51 inzendingen naar het archief verplaatst.');
        $this->get($list)->assertRedirect(url('/contact/index?zoek=test&page=1'));
        $this->get('/contact/index?zoek=test&page=1')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('rows.0.id', $keep)->where('pages.total', 1)->where('flash', '51 inzendingen naar het archief verplaatst.')
            ->where('bulkDestroy.path', '/contact/verwijderen'));
        Storage::disk('local')->assertExists($photo);

        $this->postJson('/contact/importeren', [...$form, 'old_id' => 57])->assertExactJson(['added' => false]);
        $this->get('/contact/importeren')->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('ContactImportPage', false)->where('known', [])->where('deleted', [57]));

        $this->from("/contact/edit/{$keep}")->delete("/contact/{$keep}/destroy")->assertRedirect('/contact/index');
        $this->post('/page/verwijderen', ['ids' => [1]])->assertNotFound();
    }

    /** Years later a visitor must not get the thanks for sending the form. */
    public function test_an_imported_request_is_only_mailed_to_the_company(): void
    {
        $request = ContactRequest::query()->create([...array_diff_key(self::FORM, ['my_name' => '']), 'old_id' => 5]);
        $this->connect();
        $this->graph(202);
        $this->actingAs($this->user())->post("/contact/mail/{$request->id}")->assertSessionHas('status');
        $this->assertCount(1, Http::recorded(static fn (Request $sent): bool => str_ends_with($sent->url(), '/sendMail')));
    }

    public function test_the_settings_do_not_touch_the_connection(): void
    {
        $this->actingAs($this->user());
        $settings = app(Settings::class);
        $settings->save([Settings::CLIENT_SECRET => 'heel-geheim', Settings::CLIENT_ID => 'client', Settings::SENDER => 'info@example.com']);
        $values = [Settings::RECIPIENTS => "een@example.com\ntwee@example.com", Settings::SEND_COPY => '', 'own_password' => 'geheim-wachtwoord'];
        $this->post('/instellingen', [...$values, Settings::CLIENT_SECRET => 'anders', Settings::CLIENT_ID => 'anders', Settings::SENDER => 'anders@example.com'])->assertSessionHasNoErrors();

        $this->assertSame(['heel-geheim', 'client', 'info@example.com'], [$settings->get(Settings::CLIENT_SECRET), $settings->get(Settings::CLIENT_ID), $settings->get(Settings::SENDER)]);
        $this->assertSame('', $settings->get(Settings::SEND_COPY));
        $this->assertSame(['een@example.com', 'twee@example.com'], $settings->recipients());
        $this->assertStringNotContainsString('heel-geheim', Setting::query()->findOrFail(Settings::CLIENT_SECRET)->value);
        $this->get('/instellingen')->assertOk()->assertDontSee('heel-geheim')
            ->assertSee('"name":"contact_recipients', false)->assertDontSee('"name":"graph_', false);

        $this->post('/instellingen', [...$values, Settings::RECIPIENTS => 'geen-adres'])->assertSessionHasErrors(Settings::RECIPIENTS);
    }

    public function test_every_screen_saves_only_its_own_settings(): void
    {
        $this->actingAs($this->user());
        $this->post('/instellingen/metingen', [Settings::ANALYTICS_ID => 'G-ABC123', Settings::RECIPIENTS => 'anders@example.com'])->assertSessionHasNoErrors();
        $this->post('/instellingen', [Settings::RECIPIENTS => 'een@example.com', Settings::ANALYTICS_ID => 'G-ANDERS', 'own_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $this->assertSame(['G-ABC123', ['een@example.com']], [$settings->get(Settings::ANALYTICS_ID), $settings->recipients()]);
        $this->get('/instellingen/metingen')->assertOk()->assertSee('G-ABC123')->assertDontSee('een@example.com');
        $this->post('/instellingen/metingen', [Settings::ANALYTICS_ID => "G-1');", Settings::CLARITY_ID => 'abc/../x'])
            ->assertSessionHasErrors([Settings::ANALYTICS_ID, Settings::CLARITY_ID]);
    }

    public function test_the_test_mail_shows_the_answer(): void
    {
        $this->actingAs($this->user())->post('/instellingen/testmail', ['to' => 'ik@example.com'])->assertSessionHasErrors('to');
        $this->connect();
        $this->graph(202);
        $this->post('/instellingen/testmail', ['to' => 'ik@example.com'])->assertSessionHasNoErrors()->assertSessionHas('status');
    }

    public function test_the_address_of_a_postcode_is_found_and_kept(): void
    {
        $this->pdok();
        $find = fn (string $postcode, string $number, string $suffix = '') => $this->getJson('/contact/adres?'.http_build_query(['postcode' => $postcode, 'house_number' => $number, 'suffix' => $suffix]))->assertOk();

        $find('1234 ab', '1')->assertExactJson(['address' => 'Dorpsstraat 1, 1234 AB Voorbeeld', 'message' => null])->assertCookieMissing('laravel_session');
        foreach ([['12a', ''], ['12', 'A'], ['12', '-a']] as [$number, $suffix]) {
            $find('1234AB', $number, $suffix)->assertJsonPath('address', 'Dorpsstraat 12A, 1234 AB Voorbeeld');
        }
        // One question for number 1 and one for number 12.
        Http::assertSentCount(2);

        $find('1234AB', '12')->assertJsonPath('address', null)->assertJsonPath('message', 'Bij dit huisnummer hoort een toevoeging, bijvoorbeeld A.');
        $find('1234AB', '12', 'Z')->assertJsonPath('address', null);
        $find('9999ZZ', '1')->assertJsonPath('address', null);
        Http::assertSentCount(3);
        foreach ([['9000', '12'], ['1234AB', ''], ['1234AB', '123456'], ['1234SS', '1']] as [$postcode, $number]) {
            $find($postcode, $number)->assertJsonPath('address', null);
        }
        $this->getJson('/contact/adres?postcode[]=1234AB')->assertOk()->assertJsonPath('address', null);
        Http::assertSentCount(3);
    }

    public function test_looking_up_addresses_has_a_limit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/contact/adres')->assertOk();
        }
        $this->getJson('/contact/adres')->assertStatus(429)->assertJsonStructure(['message']);
    }

    /** The address was never required, and new buildings and Belgium are not in the BAG. */
    public function test_the_form_can_be_sent_with_any_address(): void
    {
        $this->pdok();
        $cases = [
            [['postcode' => '1234ab', 'house_number' => '12', 'suffix' => 'a'], 'Dorpsstraat 12A, 1234 AB Voorbeeld'],
            [['postcode' => '9999 ZZ', 'house_number' => '3', 'suffix' => ''], '9999 ZZ 3'],
            [['postcode' => '1234AB', 'house_number' => '1', 'address' => 'Voorbeeldlaan 5, 9000 Gent'], 'Voorbeeldlaan 5, 9000 Gent'],
            [['postcode' => '', 'house_number' => ''], null],
        ];
        foreach ($cases as [$fields, $address]) {
            $this->postJson(self::ADDRESS, [...self::FORM, ...$fields])->assertOk();
            $this->assertSame($address, ContactRequest::query()->latest('id')->firstOrFail()->address);
        }
    }

    public function test_the_form_can_be_sent_when_the_lookup_is_down(): void
    {
        Http::fake(['https://api.pdok.nl/*' => Http::sequence()->push('', 500)->pushFailedConnection()]);
        $this->getJson('/contact/adres?postcode=1234AB&house_number=1')->assertOk()->assertJsonPath('address', null);

        $this->postJson(self::ADDRESS, [...self::FORM, 'postcode' => '1234AB', 'house_number' => '1'])->assertOk();
        $this->assertSame('1234AB 1', ContactRequest::query()->sole()->address);
    }

    /** 1234 AB has number 1, and number 12 with only the additions A and B. */
    private function pdok(): void
    {
        $address = static fn (string $letter): array => ['straatnaam' => 'Dorpsstraat', 'huisletter' => $letter, 'woonplaatsnaam' => 'Voorbeeld'];
        Http::fake(['https://api.pdok.nl/*' => static fn (Request $sent) => Http::response(['response' => ['docs' => match (true) {
            ! str_contains($sent->url(), 'fq=postcode%3A1234AB') => [],
            str_ends_with($sent->url(), 'fq=huisnummer%3A1') => [$address('')],
            default => [$address('A'), $address('B')],
        }]])]);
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
