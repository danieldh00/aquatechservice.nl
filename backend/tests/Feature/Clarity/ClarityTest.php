<?php

namespace Tests\Feature\Clarity;

use App\Domains\Clarity\ClarityDay;
use App\Domains\Clarity\UpdateCommand;
use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ClarityTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'aaa.bbb-1.ccc_2';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // Just after midnight in the Netherlands.
        $this->travelTo('2027-03-09 23:10:00');
    }

    public function test_a_token_that_works_is_kept_encrypted_and_not_shown(): void
    {
        $this->clarity();
        $this->login();
        $this->post('/instellingen/clarity', ['token' => ' '.self::TOKEN.' '])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Clarity is gekoppeld en zag de laatste drie dagen 40 bezoeken. De eerste cijfers staan er na middernacht.');
        Http::assertSent(static fn (Request $sent): bool => $sent->hasHeader('Authorization', 'Bearer '.self::TOKEN) && str_ends_with($sent->url(), '?numOfDays=3'));

        $this->assertSame(self::TOKEN, app(Settings::class)->get(Settings::CLARITY_TOKEN));
        $this->assertStringNotContainsString(self::TOKEN, (string) json_encode(DB::table('settings')->get()));
        $this->get('/instellingen/clarity')->assertDontSee(self::TOKEN)
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('ClarityConnectPage', false)->where('connected', true));

        $this->delete('/instellingen/clarity')->assertRedirect();
        $this->assertSame('', app(Settings::class)->get(Settings::CLARITY_TOKEN));
    }

    public function test_a_refused_token_is_not_kept(): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::response('', 401)]);
        $this->login();
        $this->post('/instellingen/clarity', ['token' => self::TOKEN])->assertSessionHasErrors(['token' => 'Clarity weigert het token. Maak in Clarity een nieuw token en vul het hier in.']);
        $this->post('/instellingen/clarity', ['token' => 'geen token'])->assertSessionHasErrors('token');
        Http::assertSentCount(1);
        $this->assertSame('', app(Settings::class)->get(Settings::CLARITY_TOKEN));
    }

    /** @return array<string, array{list<mixed>}> */
    public static function quiet(): array
    {
        return [
            'nothing' => [[]],
            'no rows' => [[['metricName' => 'Traffic', 'information' => []]]],
            // What Clarity really answered for a project without visits, on 2026-12-29.
            'zero and null' => [[
                ...array_map(static fn (string $name): array => ['metricName' => $name, 'information' => [
                    ['sessionsCount' => 0, 'sessionsWithMetricPercentage' => 0, 'sessionsWithoutMetricPercentage' => 100, 'pagesViews' => 0, 'subTotal' => 0],
                ]], ['DeadClickCount', 'ExcessiveScroll', 'RageClickCount', 'QuickbackClick', 'ScriptErrorCount', 'ErrorClickCount']),
                ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => null]]],
                ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => 0, 'totalBotSessionCount' => 0, 'distinctUserCount' => 0, 'pagesPerSessionPercentage' => null]]],
                ['metricName' => 'EngagementTime', 'information' => [['totalTime' => null, 'activeTime' => null]]],
                ...array_map(static fn (string $name): array => ['metricName' => $name, 'information' => []], ['Browser', 'Device', 'OS', 'Country', 'PageTitle', 'ReferrerUrl', 'PopularPages']),
            ]],
            'only other parts' => [[['metricName' => 'Browser', 'information' => [['name' => 'x']]]]],
        ];
    }

    /** @param  list<mixed>  $answer */
    #[DataProvider('quiet')]
    public function test_a_new_project_without_figures_can_be_connected(array $answer): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::response($answer)]);
        $this->login();
        $this->post('/instellingen/clarity', ['token' => self::TOKEN])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Clarity is gekoppeld, maar heeft nog geen bezoeken gemeld. De eerste cijfers staan er na middernacht.');
        $this->assertSame(0, Artisan::call('clarity:bijwerken'));
        $this->assertSame(0, ClarityDay::query()->sole()->sessions);
    }

    /** The pages under /hvtberegening/ went to /beregening/. */
    public function test_a_page_keeps_the_figures_of_its_old_address(): void
    {
        $day = ['seconds' => 30, 'dead_clicks' => 1, 'rage_clicks' => 0, 'quick_backs' => 2, 'errors' => 0];
        ClarityDay::query()->insert([
            ['day' => '2027-03-08', 'path' => '/hvtberegening/zwolle', 'sessions' => 1, 'scroll' => 40, ...$day],
            ['day' => '2027-03-09', 'path' => '/beregening/zwolle', 'sessions' => 2, 'scroll' => 110, ...$day],
            ['day' => '2027-03-09', 'path' => '/contact', 'sessions' => 2, 'scroll' => 100, ...$day],
        ]);
        $this->login();
        $this->get('/clarity-cijfers')->assertInertia(static fn (AssertableInertia $page) => $page->has('pages', 2)
            ->where('pages.0', ['path' => '/beregening/zwolle', 'sessions' => 3, 'scroll' => 0.5, 'seconds' => 20, 'deadClicks' => 2, 'rageClicks' => 0, 'quickBacks' => 4, 'errors' => 0])
            ->where('pages.1.path', '/contact'));
    }

    public function test_a_day_is_kept_once_and_shown(): void
    {
        $this->clarity();
        app(Settings::class)->save([Settings::CLARITY_TOKEN => self::TOKEN]);
        $this->assertSame(0, Artisan::call('clarity:bijwerken'));
        Cache::forget('clarity.asked');
        Artisan::call('clarity:bijwerken');
        Http::assertSentCount(2);
        $this->assertSame(['2027-03-09'], ClarityDay::query()->distinct()->pluck('day')->all());

        $this->login();
        $this->get('/clarity-cijfers')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('ClarityFiguresPage', false)->where('days', 28)->where('since', '09-03-2027')
            // The sample leaves these three out.
            ->where('error', 'Clarity gaf niet alles. Wat ontbrak, telt hieronder als nul: RageClickCount, QuickbackClick, ScriptErrorCount.')
            ->where('site', ['path' => '*', 'sessions' => 40, 'scroll' => 0.5, 'seconds' => 60, 'deadClicks' => 10, 'rageClicks' => 0, 'quickBacks' => 0, 'errors' => 0])
            // The two addresses of the homepage are one page.
            ->where('pages.0', ['path' => '/', 'sessions' => 30, 'scroll' => 0.7, 'seconds' => 10, 'deadClicks' => 5, 'rageClicks' => 0, 'quickBacks' => 0, 'errors' => 0])
            ->where('pages.1.path', '')->has('pages', 2));
    }

    public function test_a_failure_is_shown_and_not_asked_again_at_once(): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::sequence()->push('', 500)->push([['naam' => 'geheim', 'https://x.nl/' => ['aantal' => 3]]])]);
        app(Settings::class)->save([Settings::CLARITY_TOKEN => self::TOKEN]);
        $this->assertSame(1, Artisan::call('clarity:bijwerken'));
        $this->assertSame(0, Artisan::call('clarity:bijwerken'));
        Http::assertSentCount(1);
        $this->login();
        $this->get('/clarity-cijfers')->assertInertia(static fn (AssertableInertia $page) => $page->where('error', 'Clarity gaf een fout (500). Probeer het later opnieuw.'));

        // Another kind of answer is no day with zero visits. Only its shape is shown.
        $this->travel(7)->hours();
        $this->assertSame(1, Artisan::call('clarity:bijwerken'));
        $this->assertSame('Clarity gaf een antwoord dat de website niet kent (status 200, vorm: [{naam: string, ?: {aantal: int}}]).', Cache::get(UpdateCommand::ERROR));
        $this->assertSame(0, ClarityDay::query()->count());
    }

    public function test_nothing_is_asked_without_a_token(): void
    {
        $this->assertSame(0, Artisan::call('clarity:bijwerken'));
        Http::assertNothingSent();
    }

    /** With the texts and numbers as Clarity mixes them. */
    private function clarity(): void
    {
        $row = static fn (string $sessions, int $percentage): array => ['sessionsCount' => $sessions, 'sessionsWithMetricPercentage' => $percentage, 'subTotal' => '9'];
        $home = ['Url' => 'https://aquatechservice.nl/'];
        $clicked = ['Url' => 'https://aquatechservice.nl/?gclid=abc'];
        $other = ['Url' => 'https://aquatechservice.nl/bestaat-niet'];
        $site = [
            ['metricName' => 'DeadClickCount', 'information' => [$row('40', 25)]],
            ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => 50]]],
            ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '45', 'totalBotSessionCount' => '5']]],
            ['metricName' => 'EngagementTime', 'information' => [['totalTime' => '9000', 'activeTime' => '2400']]],
        ];
        $pages = [
            ['metricName' => 'DeadClickCount', 'information' => [[...$row('20', 25), ...$home], [...$row('10', 0), ...$clicked]]],
            ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => 80, ...$home], ['averageScrollDepth' => 50, ...$clicked]]],
            ['metricName' => 'Traffic', 'information' => [
                ['totalSessionCount' => '20', 'totalBotSessionCount' => '0', ...$home],
                ['totalSessionCount' => '10', 'totalBotSessionCount' => '0', ...$clicked],
                ['totalSessionCount' => '1', 'totalBotSessionCount' => '0', ...$other],
            ]],
            ['metricName' => 'EngagementTime', 'information' => [['totalTime' => '400', 'activeTime' => '300', ...$home]]],
        ];
        Http::fake(['https://www.clarity.ms/export-data/api/v1/project-live-insights*' => static fn (Request $sent) => Http::response(isset($sent['dimension1']) ? $pages : $site)]);
    }

    private function login(): void
    {
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }
}
