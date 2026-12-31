<?php

namespace Tests\Feature\SearchConsole;

use App\Domains\Cms\Http\SettingsController;
use App\Domains\Cms\User;
use App\Domains\SearchConsole\FiguresController;
use App\Domains\SearchConsole\WorkArea;
use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Daniël, 2026-12-31: places where the company does not work must not count in the figures of Google. */
final class WorkAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['inertia.testing.ensure_pages_exist' => false]);
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    #[TestWith(['beregening zwolle', false])]
    #[TestWith(['beregening maastricht', true])]
    #[TestWith(['Beregening Den Haag', true])]
    #[TestWith(["waterbron 's-hertogenbosch", true])]
    #[TestWith(["beregening 't harde", false])]
    #[TestWith(['beregening bunschoten', false])]
    #[TestWith(['beregening tussen zwolle en maastricht', false])]
    #[TestWith(['beregening nieuw beerta', true])]
    #[TestWith(['tuinberegening aanleggen', false])]
    // Also places, but not here.
    #[TestWith(['beregening velden en weiden', false])]
    #[TestWith(['wat is het best voor een tuin', false])]
    #[TestWith(['beregening onbekendeplaats', false])]
    // The exceptions.
    #[TestWith(['beregening goes', false])]
    #[TestWith(['beregening harderwijk', true])]
    #[TestWith(['beregening limburg', true])]
    #[TestWith(['', false])]
    public function test_which_searches_are_outside(string $search, bool $isOutside): void
    {
        $this->assertFalse(app(WorkArea::class)->isOutside($search), 'Without a distance every place counts.');
        app(Settings::class)->save([Settings::WORK_KM => '50', Settings::WORK_ALSO => 'Goes', Settings::WORK_NOT => "Harderwijk\nLimburg"]);
        $this->assertSame($isOutside, app(WorkArea::class)->isOutside($search));
    }

    public function test_the_screen_saves_only_what_it_knows(): void
    {
        $good = [Settings::WORK_FROM => 'Nunspeet', Settings::WORK_KM => '60', Settings::WORK_ALSO => "Goes, Echt\n'T HARDE", Settings::WORK_NOT => 'Limburg'];
        $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_FROM => 'Nergenshuizen'])->assertSessionHasErrors(Settings::WORK_FROM);
        $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_FROM => ''])->assertSessionHasErrors(Settings::WORK_FROM);
        $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_ALSO => 'Zwole'])->assertSessionHasErrors([Settings::WORK_ALSO => 'Zwole staat niet in de lijst met Nederlandse woonplaatsen. Controleer de spelling.']);
        foreach (['0', '-5', '60 km', '401', '1.5'] as $km) {
            $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_KM => $km])->assertSessionHasErrors(Settings::WORK_KM);
        }
        $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_NOT => str_repeat('a', 2001)])->assertSessionHasErrors(Settings::WORK_NOT);
        $this->assertNull(app(WorkArea::class)->label());

        $this->post(SettingsController::WORK_AREA, $good)->assertSessionHasNoErrors();
        $this->assertSame('tot 60 km van Nunspeet', app(WorkArea::class)->label());
        $this->post(SettingsController::WORK_AREA, [...$good, Settings::WORK_KM => ''])->assertSessionHasNoErrors();
        $this->assertNull(app(WorkArea::class)->label());
    }

    public function test_searches_and_pages_outside_do_not_count_from_the_next_view_on(): void
    {
        $this->connected();
        $site = 'https://aquatechservice.nl';
        $row = static fn (array $keys, int $clicks, int $impressions, float $position): array => ['keys' => $keys, 'clicks' => $clicks, 'impressions' => $impressions, 'position' => $position];
        Http::fake(static fn (Request $request) => Http::response(match ($request['dimensions'] ?? null) {
            ['page', 'query'] => ['rows' => [$row(["{$site}/beregening/zwolle", 'beregening zwolle'], 3, 30, 10), $row(["{$site}/beregening/zwolle", 'beregening maastricht'], 1, 10, 40), $row(["{$site}/contact", 'beregening maastricht'], 1, 10, 40)]],
            ['query'] => ['rows' => [$row(['beregening zwolle'], 3, 30, 10), $row(['beregening maastricht'], 2, 20, 40)]],
            ['page'] => ['rows' => [$row(["{$site}/beregening/zwolle"], 4, 40, 25), $row(["{$site}/beregening/maastricht"], 2, 20, 40), $row(["{$site}/contact"], 1, 10, 40)]],
            default => match (true) {
                $request->url() === 'https://oauth2.googleapis.com/token' => ['access_token' => 'token'],
                str_ends_with($request->url(), '/query') => ['rows' => [$row([], 10, 100, 16)]],
                default => [],
            },
        }));

        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->where('areaPath', SettingsController::WORK_AREA)
            ->loadDeferredProps(static fn (AssertableInertia $page) => $page->where('report.now.clicks', 10)->has('report.queries', 2)->where('report.area', null)->where('report.outside', [])));

        app(Settings::class)->save([Settings::WORK_KM => '50']);
        // What Google does not tell by search stays: 100 seen, 20 of them about Maastricht.
        $left = ['clicks' => 8, 'impressions' => 80, 'position' => 10];
        $this->get(FiguresController::PATH)->assertInertia(static fn (AssertableInertia $page) => $page->loadDeferredProps(static fn (AssertableInertia $page) => $page
            ->where('report.now', $left)->where('report.before', $left)
            ->has('report.queries', 1)->where('report.queries.0.name', 'beregening zwolle')
            ->where('report.pages', [['name' => '/beregening/zwolle', 'clicks' => 3, 'impressions' => 30, 'position' => 20]])
            ->where('report.area', 'tot 50 km van Nunspeet')->where('report.outside', ['beregening maastricht'])->missing('report.queriesBefore')));
        Http::assertSentCount(8);
    }

    private function connected(): void
    {
        $pair = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($pair);
        openssl_pkey_export($pair, $key);
        self::assertIsString($key);
        app(Settings::class)->save([Settings::SEARCH_EMAIL => 'website@example.iam.gserviceaccount.com', Settings::SEARCH_KEY => $key, Settings::SEARCH_SITE => 'sc-domain:aquatechservice.nl']);
    }
}
