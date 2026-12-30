<?php

namespace Tests\Feature\Seo;

use App\Domains\Cms\User;
use App\Domains\Seo\AiModels;
use App\Domains\Seo\ContentPages;
use App\Domains\Seo\SeoSuggestionController;
use App\Domains\Settings\Settings;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class SeoSuggestTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'sk-ant-api03-test_sleutel-1';

    private const string PIXEL = 'iVBORw0KGgo=';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_only_a_user_gets_a_proposal(): void
    {
        $page = $this->page();
        app('auth')->forgetGuards();
        $this->flushSession();
        $this->post($this->path($page))->assertRedirect('/login');
        $this->get('/instellingen/ai')->assertRedirect('/login');
    }

    public function test_the_key_is_kept_secret(): void
    {
        $this->from('/instellingen/ai')->post('/instellingen/ai', ['ai_key' => 'geen-sleutel', 'ai_model' => ''])->assertSessionHasErrors('ai_key');
        $this->assertNull(session()->getOldInput('ai_key'));
        $this->post('/instellingen/ai', ['ai_key' => self::KEY, 'ai_model' => 'gpt'])->assertSessionHasErrors('ai_model');

        $this->post('/instellingen/ai', ['ai_key' => ' '.self::KEY.' ', 'ai_model' => 'claude-sonnet-5-6'])->assertSessionHasNoErrors();
        $this->assertSame(self::KEY, app(Settings::class)->get(Settings::AI_KEY));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode(DB::table('settings')->get()));

        // An empty field keeps the key.
        $this->post('/instellingen/ai', ['ai_key' => '', 'ai_model' => ''])->assertSessionHasNoErrors();
        $this->assertSame(self::KEY, app(Settings::class)->get(Settings::AI_KEY));
        $this->get('/instellingen/ai')->assertOk()->assertDontSee(self::KEY)->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('AiPage', false)->where('hasKey', true)->where('fields.0.value', ''));

        $this->delete('/instellingen/ai');
        $this->assertSame('', app(Settings::class)->get(Settings::AI_KEY));
    }

    public function test_testing_the_key_sends_no_content(): void
    {
        $this->useKey();
        Http::fake(['api.anthropic.com/v1/models/'.AiModels::DEFAULT => Http::sequence()->push(['id' => AiModels::DEFAULT])->push(['error' => ['type' => 'authentication_error']], 401)]);
        $this->post('/instellingen/ai/test')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->post('/instellingen/ai/test')->assertSessionHasErrors('test');
        Http::assertSent(static fn (Request $request): bool => $request->method() === 'GET' && $request->body() === '' && $request->hasHeader('x-api-key', self::KEY));
    }

    public function test_a_proposal_from_the_content_of_the_page_only(): void
    {
        $this->useKey();
        $page = $this->page(['meta_title' => null, 'text1' => '<p>Wij boren bronnen.</p><img src="data:image/png;base64,'.self::PIXEL.'">']);
        $this->answer(['title' => " <b>Over ons</b>\n bedrijf ", 'description' => 'Wie wij zijn en hoe wij bronnen boren.', 'alts' => ['Een boorwagen', 'te veel'], 'questions' => ['Niet gevraagd?']]);

        $this->post($this->path($page))->assertOk()->assertExactJson(['suggestion' => [
            'title' => 'Over ons bedrijf',
            'description' => 'Wie wij zijn en hoe wij bronnen boren.',
            'alts' => [['place' => 'Tekst 1', 'number' => 1, 'text' => 'Een boorwagen']],
            'questions' => [],
            'dropped' => false,
        ]]);
        $this->assertDatabaseHas('pages', ['id' => $page->id, 'meta_title' => null, 'meta_description' => null]);

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $body = $request->body();

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request['model'] === AiModels::DEFAULT
                && str_contains($body, 'Wij boren bronnen.')
                && substr_count($body, self::PIXEL) === 1
                && ! str_contains($body, 'beheer@example.com');
        });
    }

    public function test_the_same_content_is_asked_once_until_the_user_wants_another(): void
    {
        $this->useKey();
        $page = $this->page();
        $this->answer(['title' => '', 'description' => 'Eerste.', 'alts' => [], 'questions' => []]);
        $this->post($this->path($page))->assertJsonPath('suggestion.description', 'Eerste.');
        $this->post($this->path($page));
        Http::assertSentCount(1);
        $this->post($this->path($page), ['again' => true]);
        Http::assertSentCount(2);
        $page->update(['text1' => 'Een andere tekst.']);
        $this->post($this->path($page));
        Http::assertSentCount(3);
    }

    #[TestWith(['Al 37 jaar uw bronboorder.'])]
    #[TestWith(['Kijk op www.example.com voor meer.'])]
    public function test_an_invented_number_or_an_address_is_dropped(string $text): void
    {
        $this->useKey();
        $page = $this->page(['text1' => 'Wij boren bronnen.']);
        $this->answer(['title' => '', 'description' => $text, 'alts' => [], 'questions' => []]);
        $this->post($this->path($page))->assertJsonPath('suggestion.description', '')->assertJsonPath('suggestion.dropped', true);
    }

    #[TestWith([401, 'end_turn', 'weigert de API-sleutel'])]
    #[TestWith([429, 'end_turn', 'even geen verzoeken'])]
    #[TestWith([529, 'end_turn', 'fout (529)'])]
    #[TestWith([200, 'refusal', 'geen bruikbaar voorstel'])]
    #[TestWith([200, 'max_tokens', 'geen bruikbaar voorstel'])]
    public function test_a_failure_says_what_is_wrong(int $status, string $stop, string $message): void
    {
        $this->useKey();
        $this->answer(['title' => '', 'description' => 'x', 'alts' => [], 'questions' => []], $status, $stop);
        $error = $this->post($this->path($this->page()))->assertOk()->assertJsonMissingPath('suggestion')->json('error');
        $this->assertIsString($error);
        $this->assertStringContainsString($message, $error);
    }

    public function test_when_there_is_nothing_to_ask(): void
    {
        $this->post($this->path($this->page()))->assertJsonPath('error', 'Er is nog geen API-sleutel ingevuld.');
        $this->useKey();
        $this->post(SeoSuggestionController::PATH.'/pages:999999')->assertJsonPath('error', 'Deze pagina bestaat niet meer.');
        $this->post(SeoSuggestionController::PATH.'/contact_requests:1')->assertNotFound();

        RateLimiter::increment('seo-ai', 86400, 100);
        $error = $this->post($this->path($this->page()))->json('error');
        $this->assertIsString($error);
        $this->assertStringContainsString('vandaag al 100', $error);
        Http::assertNothingSent();
    }

    public function test_the_form_offers_a_proposal_only_where_ai_can_help(): void
    {
        $page = $this->page();
        $this->get("/page/edit/{$page->id}")->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('seoAi.path', $this->path($page))->where('seoAi.ready', false));
        $page->update(['meta_description' => str_repeat('Over ons bedrijf. ', 5)]);
        $this->get("/page/edit/{$page->id}")->assertInertia(static fn (AssertableInertia $inertia) => $inertia->where('seoAi', null));
        $this->get('/step/aanmaken')->assertInertia(static fn (AssertableInertia $inertia) => $inertia->where('seoAi', null));

        // The title of a service is its heading too: no proposal for it.
        $service = Service::query()->firstOrFail();
        $service->update(['title' => str_repeat('lang ', 14), 'meta_description' => null]);
        $this->useKey();
        $this->answer(['title' => 'Nieuwe titel', 'description' => 'Een omschrijving.', 'alts' => [], 'questions' => []]);
        $this->post($this->path($service))->assertJsonPath('suggestion.title', '')->assertJsonPath('suggestion.description', 'Een omschrijving.');
    }

    public function test_a_proposal_for_the_alt_text_of_one_photo(): void
    {
        Storage::fake('public');
        $path = 'images/1767100000_pomp.png';
        $photo = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        Storage::disk('public')->put($path, (string) base64_decode($photo, true));
        $page = $this->page(['text1' => '<p>Wij boren bronnen.</p>', 'text2' => '<img src="/storage/images/ander.png"><img src="/storage/'.$path.'">']);
        $ask = fn (string $photo, bool $again = false): TestResponse => $this->postJson('/project/cms/images/voorstel', ['key' => ContentPages::key($page), 'path' => $photo, 'again' => $again])->assertOk();
        $this->get('/project/cms/images')->assertInertia(static fn (AssertableInertia $inertia) => $inertia->where('ai.ready', false));
        $ask($path)->assertExactJson(['error' => 'Er is nog geen API-sleutel ingevuld.']);

        $this->useKey();
        $this->get('/project/cms/images')->assertInertia(static fn (AssertableInertia $inertia) => $inertia->where('ai', ['path' => '/project/cms/images/voorstel', 'ready' => true]));
        $this->answer(['title' => 'Niet gevraagd', 'description' => '', 'alts' => [" Een <b>pomp</b>\n in een put "], 'questions' => []]);
        $ask($path)->assertExactJson(['alt' => 'Een pomp in een put']);
        $ask($path);
        Http::assertSentCount(1);
        $ask($path, true);
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => substr_count($request->body(), '"type":"image"') === 1
            && str_contains($request->body(), 'Wij boren bronnen.') && ! str_contains($request->body(), 'beheer@example.com'));
        // Nothing is saved.
        $this->assertStringNotContainsString('alt=', $page->refresh()->text2 ?? '');

        // Not there, not in a text of this page, and wrong input.
        $ask('images/ander.png')->assertJsonMissingPath('alt');
        $ask('images/elders.png')->assertJsonMissingPath('alt');
        $this->postJson('/project/cms/images/voorstel', ['key' => 'users:1', 'path' => '../.env'])->assertJsonValidationErrors(['key', 'path']);
        Http::assertSentCount(2);
    }

    public function test_a_kept_proposal_for_a_photo_cannot_be_asked_without_end_either(): void
    {
        foreach (range(1, 20) as $ignored) {
            $this->postJson('/project/cms/images/voorstel')->assertUnprocessable();
        }
        $this->postJson('/project/cms/images/voorstel')->assertTooManyRequests();
    }

    public function test_one_question_at_a_time_so_that_the_site_keeps_its_workers(): void
    {
        $this->useKey();
        $page = $this->page();
        $inside = null;
        Http::fake(['api.anthropic.com/v1/messages' => function () use ($page, &$inside) {
            // Somebody else asks while the first answer is being written.
            $inside ??= $this->post($this->path($page), ['again' => true])->json('error');

            return Http::response(['stop_reason' => 'refusal', 'content' => []]);
        }]);
        $this->post($this->path($page))->assertJsonPath('error', 'De AI gaf geen bruikbaar voorstel. Probeer het opnieuw.');
        $this->assertSame('Er wordt al een voorstel geschreven. Probeer het zo nog eens.', $inside);
        Http::assertSentCount(1);
        // Also after a failure the next one can start.
        $this->post($this->path($page));
        Http::assertSentCount(2);
    }

    private function useKey(): void
    {
        app(Settings::class)->save([Settings::AI_KEY => self::KEY]);
    }

    /** @param  array<string, mixed>  $values */
    private function page(array $values = []): Page
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['meta_title' => 'Over ons', 'meta_description' => null, 'image3' => null, 'text1' => 'Een eigen tekst.', ...$values]);

        return $page;
    }

    private function path(Page|Service $item): string
    {
        return SeoSuggestionController::PATH.'/'.ContentPages::key($item);
    }

    /** @param  array<string, mixed>  $answer */
    private function answer(array $answer, int $status = 200, string $stop = 'end_turn'): void
    {
        Http::fake(['api.anthropic.com/v1/messages' => Http::response([
            'stop_reason' => $stop,
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($answer)]],
        ], $status)]);
    }
}
