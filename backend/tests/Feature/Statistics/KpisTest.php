<?php

namespace Tests\Feature\Statistics;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\ContactClick;
use App\Domains\Statistics\CookieAnswer;
use App\Domains\Statistics\PageView;
use App\Domains\Statistics\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class KpisTest extends TestCase
{
    use RefreshDatabase;

    private const array BROWSER = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0', 'Sec-Fetch-Site' => 'same-origin'];

    protected function setUp(): void
    {
        parent::setUp();
        // Just after midnight in the Netherlands, still the day before in UTC.
        $this->travelTo('2027-03-09 23:30:00');
    }

    public function test_a_visit_and_its_next_pages_are_totals_of_the_day(): void
    {
        $this->post('/bezoek', ['path' => '/', 'from' => 'www.google.com'], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->post('/bezoek', ['path' => '/', 'from' => 'www.google.nl'], self::BROWSER);
        $this->post('/bezoek', ['path' => '/Diensten/'], self::BROWSER);
        $this->post('/bezoek', ['path' => '/hvtberegening/zomaar-iets', 'from' => ''], self::BROWSER);

        $this->post('/bezoek', ['path' => '/contact', 'from' => 'www.google.com', 'ad' => '1'], self::BROWSER);

        $this->assertSame([
            ['2027-03-10', '', 'direct', 1],
            ['2027-03-10', '/', 'google', 2],
            ['2027-03-10', '/contact', 'ad', 1],
            ['2027-03-10', '/diensten', '', 1],
        ], $this->counted());
    }

    /** @return array<string, array{array<string, string>}> */
    public static function others(): array
    {
        return [
            'a bot' => [['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']],
            'no browser' => [['User-Agent' => '']],
            'another site' => [['Sec-Fetch-Site' => 'cross-site']],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('others')]
    public function test_what_is_no_visitor_does_not_count(array $headers): void
    {
        $this->post('/bezoek', ['path' => '/', 'from' => ''], [...self::BROWSER, ...$headers])->assertNoContent();
        $this->post('/keuze', ['event' => 'shown'], [...self::BROWSER, ...$headers])->assertNoContent();
        $this->assertSame([], $this->counted());
        $this->assertSame([], $this->cookieAnswers());
    }

    public function test_the_company_itself_does_not_count(): void
    {
        $this->withUnencryptedCookie(config()->string('session.cookie'), 'x')
            ->post('/bezoek', ['path' => '/', 'from' => ''], self::BROWSER)->assertNoContent();
        $this->post('/keuze', ['event' => 'shown'], self::BROWSER)->assertNoContent();
        $this->assertSame([], $this->counted());
        $this->assertSame([], $this->cookieAnswers());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function addresses(): array
    {
        return [
            'the address itself' => ["198.51.100.7\n203.0.113.9", '203.0.113.9', false],
            'its neighbour' => ['203.0.113.9', '203.0.113.10', true],
            'in the range' => ['203.0.113.8/29', '203.0.113.15', false],
            'past the range' => ['203.0.113.8/29', '203.0.113.16', true],
            'another device on the same IPv6 network' => ['2001:db8:1:2::5', '2001:db8:1:2:aaaa:bbbb:cccc:dddd', false],
            'another IPv6 network' => ['2001:db8:1:2::5', '2001:db8:1:3::5', true],
            'the IPv6 range of all networks' => ['2001:db8:1::/48', '2001:db8:1:3::5', false],
            'IPv6 while only IPv4 is set' => ['203.0.113.9', '2001:db8:1:2::5', true],
            'nothing set' => ['', '203.0.113.9', true],
        ];
    }

    #[DataProvider('addresses')]
    public function test_own_addresses_do_not_count(string $setting, string $visitor, bool $counts): void
    {
        $this->measuring($setting)->assertSessionHasNoErrors();
        $this->withServerVariables(['REMOTE_ADDR' => $visitor])
            ->post('/bezoek', ['path' => '/', 'from' => ''], self::BROWSER)->assertNoContent();
        $this->post('/keuze', ['event' => 'agreed'], self::BROWSER)->assertNoContent();
        $this->post('/contactwijze', ['event' => 'phone'], self::BROWSER)->assertNoContent();
        $this->assertCount($counts ? 1 : 0, $this->counted());
        $this->assertSame($counts ? 1 : 0, ContactClick::query()->count());
        $this->assertCount($counts ? 1 : 0, $this->cookieAnswers());
    }

    public function test_only_good_addresses_can_be_set(): void
    {
        foreach (['kantoor', '203.0.113.300', '192.168.1.0/24', '203.0.113.0/8', '203.0.113.0/33', '203.0.113.0/', '2001:db8::/16', '2001:db8::/129'] as $line) {
            $this->measuring("203.0.113.9\n{$line}")->assertSessionHasErrors(Settings::OWN_ADDRESSES);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/instellingen/metingen')->assertOk()->assertSee('Je zit nu op 198.51.100.7');
    }

    public function test_one_address_cannot_count_without_end(): void
    {
        for ($i = 0; $i < 65; $i++) {
            $this->post('/bezoek', ['path' => '/', 'from' => ''], self::BROWSER)->assertNoContent();
        }
        $this->assertSame([['2027-03-10', '/', 'direct', 60]], $this->counted());
    }

    public function test_the_answers_to_the_cookie_notice_are_totals_of_the_day(): void
    {
        foreach (['shown', 'shown', 'agreed', 'refused', 'something', ''] as $event) {
            $this->post('/keuze', ['event' => $event], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        }
        $this->post('/keuze', ['event' => ['shown']], self::BROWSER)->assertNoContent();
        $this->post('/bezoek', ['path' => ['/'], 'from' => ''], self::BROWSER)->assertNoContent();
        $this->assertSame([], $this->counted());
        $this->assertSame([['2027-03-10', 'agreed', 1], ['2027-03-10', 'refused', 1], ['2027-03-10', 'shown', 2]], $this->cookieAnswers());
    }

    public function test_the_cookie_figures_compare_with_the_period_before_once_that_was_counted(): void
    {
        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('cookies', ['since' => null, 'now' => ['shown' => 0, 'agreed' => 0, 'refused' => 0], 'before' => null, 'bars' => []]));

        $this->answers('2027-03-09', 10, 3, 2);
        $this->answers('2027-03-10', 5, 1, 0);
        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('cookies.since', '09-03-2027')->where('cookies.before', null)
            ->where('cookies.now', ['shown' => 15, 'agreed' => 4, 'refused' => 2])
            ->where('cookies.bars', [
                ['from' => '09-03', 'until' => '09-03', 'shown' => 10, 'agreed' => 3, 'refused' => 2],
                ['from' => '10-03', 'until' => '10-03', 'shown' => 5, 'agreed' => 1, 'refused' => 0],
            ]));

        $this->answers('2027-02-25', 8, 1, 1);
        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('cookies.before', ['shown' => 8, 'agreed' => 1, 'refused' => 1])->has('cookies.bars', 7));
        $this->figures('?periode=91')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('cookies.now.shown', 23)->where('cookies.bars.0.until', '03-03')->has('cookies.bars', 2));
    }

    public function test_clicks_on_the_phone_number_and_whatsapp_are_totals_of_the_day(): void
    {
        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('contact', ['since' => null, 'now' => ['phone' => 0, 'whatsapp' => 0], 'before' => null, 'bars' => []]));
        $this->flushSession();

        foreach (['phone', 'phone', 'whatsapp', 'something', ''] as $event) {
            $this->post('/contactwijze', ['event' => $event], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        }
        $this->post('/contactwijze', ['event' => ['phone']], self::BROWSER)->assertNoContent();
        $this->post('/contactwijze', ['event' => 'phone'], [...self::BROWSER, 'Sec-Fetch-Site' => 'cross-site'])->assertNoContent();

        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('contact.since', '10-03-2027')->where('contact.now', ['phone' => 2, 'whatsapp' => 1])->where('contact.before', null)
            ->where('contact.bars', [['from' => '10-03', 'until' => '10-03', 'phone' => 2, 'whatsapp' => 1]])
            ->where('cookies.since', null));
    }

    public function test_the_source_of_a_visit(): void
    {
        $hosts = ['', 'www.google.nl', 'com.google.android.googlequicksearchbox', 'gemini.google.com', 'www.bing.com', 'l.facebook.com', 'notgoogle.example', 'netflix.com'];
        $this->assertSame(
            ['direct', 'google', 'google', 'ai', 'search', 'social', 'other', 'other'],
            array_map(static fn (string $host): string => Source::fromHost($host)->value, $hosts),
        );
    }

    public function test_the_figures_compare_with_the_period_before(): void
    {
        $this->views('2027-02-01', '/', 'direct', 5);
        $this->views('2027-03-03', '/', 'google', 10);
        $this->views('2027-03-10', '/', 'google', 30);
        $this->views('2027-03-10', '/contact', '', 12);
        $this->views('2027-03-10', '/diensten', 'direct', 10);
        $this->request('2027-03-02 12:00:00');
        // In the Netherlands this is the 10th.
        $this->request('2027-03-09 23:15:00');
        $this->request('2027-03-08 12:00:00', source: 'google');
        // Of the old CMS: without a date, or with one.
        $this->request(null, 7);
        $this->request('2027-03-08 12:00:00', 8);

        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('kpis.days', 7)->where('kpis.from', '04-03-2027')->where('kpis.since', '01-02-2027')
            ->where('kpis.now', ['requests' => 2, 'visits' => 40, 'views' => 52, 'rate' => 0.05])
            ->where('kpis.before', ['requests' => 1, 'visits' => 10, 'views' => 10, 'rate' => 0.1, 'hasRequests' => true, 'hasVisits' => true])
            ->has('kpis.bars', 7)
            ->where('kpis.bars.6', ['from' => '10-03', 'until' => '10-03', 'requests' => 1, 'visits' => 40])
            ->where('kpis.pages.0', ['path' => '/', 'views' => 30, 'visits' => 30])
            ->where('kpis.pages.1', ['path' => '/contact', 'views' => 12, 'visits' => 0])
            ->where('kpis.sources', [
                ['label' => 'Google', 'visits' => 30, 'requests' => 1],
                ['label' => 'Rechtstreeks of onbekend', 'visits' => 10, 'requests' => 0],
                ['label' => 'Niet bekend', 'visits' => 0, 'requests' => 1],
            ]));
    }

    /** The pages under /hvtberegening/ went to /beregening/. */
    public function test_a_page_keeps_the_visits_to_its_old_address(): void
    {
        $this->views('2027-03-09', "/hvtberegening/'t harde", 'google', 8);
        $this->views('2027-03-10', '/beregening/t-harde', 'google', 5);
        $this->views('2027-03-10', '/contact', 'direct', 10);
        $this->post('/bezoek', ['path' => '/hvtberegening/Zwolle', 'from' => ''], self::BROWSER);

        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page->where('kpis.pages', [
            ['path' => '/beregening/t-harde', 'views' => 13, 'visits' => 13],
            ['path' => '/contact', 'views' => 10, 'visits' => 10],
            ['path' => '/beregening/zwolle', 'views' => 1, 'visits' => 1],
        ]));
    }

    public function test_a_time_that_was_not_counted_is_unknown(): void
    {
        $this->views('2027-03-09', '/', 'direct', 4);
        // From before the counting, so not in the share of visits.
        $this->request('2027-03-07 12:00:00');
        $this->request('2027-03-09 12:00:00');

        $this->figures('?periode=7')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('kpis.now', ['requests' => 2, 'visits' => 4, 'views' => 4, 'rate' => 0.25])
            ->where('kpis.before.hasRequests', false)->where('kpis.before.hasVisits', false)
            ->where('kpis.bars.2.requests', null)->where('kpis.bars.3.requests', 1)
            ->where('kpis.bars.4.visits', null)->where('kpis.bars.5.visits', 4)->where('kpis.bars.6.visits', 0));
    }

    public function test_the_screen_works_without_any_figures_and_with_an_unknown_period(): void
    {
        $this->figures('?periode=5')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('kpis.days', 28)->where('kpis.since', null)->where('kpis.now.rate', null)->has('kpis.bars', 28));
        $this->figures('?periode=364')->assertInertia(static fn (AssertableInertia $page) => $page->has('kpis.bars', 13)
            ->where('kpis.bars.12.until', '10-03'));
    }

    public function test_the_dashboard_only_has_the_totals_the_newest_requests_and_failed_mails(): void
    {
        $this->figures('', '/dashboard')->assertInertia(static fn (AssertableInertia $page) => $page
            ->has('latest', 0)->where('failedMails', 0)->where('kpis.now.requests', 0));

        $this->views('2027-03-10', '/', 'direct', 14);
        $this->request('2020-01-01 12:00:00', 8);
        foreach (range(1, 6) as $day) {
            $this->request("2027-03-0{$day} 12:00:00");
        }
        ContactRequest::query()->update(['mailed_at' => now()]);
        $newest = ContactRequest::query()->latest('id')->firstOrFail();
        $newest->update(['mail_error' => 'Geen verbinding']);

        $this->figures('?periode=7', '/dashboard')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('kpis.days', 28)->where('kpis.now.requests', 6)->where('kpis.now.visits', 14)
            ->missing('kpis.bars')->missing('kpis.pages')->missing('kpis.sources')
            ->has('latest', 5)->where('latest.0.editPath', "/contact/edit/{$newest->id}")
            ->where('latest.0.cells.date', '06-03-2027 13:00')->where('latest.4.cells.date', '02-03-2027 13:00')
            ->where('failedMails', 1));
    }

    /** @return TestResponse<Response> */
    private function measuring(string $addresses): TestResponse
    {
        return $this->actingAs($this->user())->post('/instellingen/metingen', [Settings::OWN_ADDRESSES => $addresses]);
    }

    private function user(): User
    {
        return User::query()->firstOrCreate(['email' => 'beheer@example.com'], ['name' => 'Beheer', 'password' => 'geheim-wachtwoord']);
    }

    /** @return TestResponse<Response> */
    private function figures(string $query, string $path = '/bezoekcijfers'): TestResponse
    {
        return $this->actingAs($this->user())->get($path.$query)->assertOk();
    }

    /** @return list<array{string, string, string, int}> */
    private function counted(): array
    {
        return array_values(PageView::query()->orderBy('path')->orderBy('source')->get()
            ->map(static fn (PageView $row): array => [$row->day, $row->path, $row->source, $row->views])->all());
    }

    /** @return list<array{string, string, int}> */
    private function cookieAnswers(): array
    {
        return array_values(CookieAnswer::query()->orderBy('event')->get()
            ->map(static fn (CookieAnswer $row): array => [$row->day, $row->event, $row->times])->all());
    }

    private function answers(string $day, int $shown, int $agreed, int $refused): void
    {
        foreach (compact('shown', 'agreed', 'refused') as $event => $times) {
            CookieAnswer::query()->insert(['day' => $day, 'event' => $event, 'times' => $times]);
        }
    }

    private function views(string $day, string $path, string $source, int $views): void
    {
        PageView::query()->insert(['day' => $day, 'path' => $path, 'source' => $source, 'views' => $views]);
    }

    private function request(?string $sentAt, ?int $oldId = null, ?string $source = null): void
    {
        $request = new ContactRequest(['first_name' => 'Jan', 'last_name' => 'Jansen', 'email' => 'jan@example.com', 'message' => 'Test', 'old_id' => $oldId, 'source' => $source]);
        $request->timestamps = false;
        $request->setCreatedAt($sentAt);
        $request->save();
    }
}
