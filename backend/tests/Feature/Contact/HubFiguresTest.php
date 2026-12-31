<?php

namespace Tests\Feature\Contact;

use App\Domains\Contact\ContactRequest;
use App\Domains\Contact\Hub;
use App\Domains\Contact\HubFigures;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\ContactClick;
use App\Domains\Statistics\PageView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The figures for the Hub (Melding: TAK-0628). */
final class HubFiguresTest extends TestCase
{
    use RefreshDatabase;

    private const string FIGURES = 'https://hub.example.com'.HubFigures::PATH;

    /** What Google answers now. */
    private int $google = 500;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 12:00:00');
        Http::preventStrayRequests();
    }

    public function test_the_finished_reports_go_once_an_hour_without_anything_about_a_visitor(): void
    {
        Http::fake([self::FIGURES => Http::response(['ok' => true])]);
        PageView::query()->insert(['day' => '2026-12-30', 'path' => '/', 'source' => 'google', 'views' => 4]);
        ContactClick::query()->insert(['day' => '2026-12-31', 'event' => 'phone', 'times' => 3]);
        ContactRequest::query()->create(['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo', 'hub_number' => 'AS-1']);
        $this->forward();
        Http::assertNothingSent();

        $this->connect();
        $this->forward();
        $this->forward();
        Http::assertSentCount(1);
        Http::assertSent(static function (Request $sent): bool {
            $body = $sent->body();
            $month = data_get($sent->data(), 'visits.28');

            return $sent->method() === 'PUT' && $sent->hasHeader('Authorization', 'Bearer '.str_repeat('a', 64)) && array_keys((array) $sent['visits']) === [7, 28, 91, 364]
                && data_get($month, 'now') === ['requests' => 1, 'visits' => 4, 'views' => 4] && data_get($month, 'before') === ['requests' => null, 'visits' => null, 'views' => null]
                && data_get($month, 'contact') === ['phone' => 3, 'whatsapp' => 0] && data_get($month, 'bars.0.visits') === null && data_get($month, 'pages.0.path') === '/'
                && $sent['search'] === null && ! str_contains($body, 'Bezoeker') && ! str_contains($body, 'example.com');
        });
        $this->travel(61)->minutes();
        $this->forward();
        Http::assertSentCount(2);
    }

    public function test_the_figures_of_google_go_along_and_without_them_the_rest_still_goes(): void
    {
        $this->connect();
        $pair = openssl_pkey_new(['private_key_bits' => 2048]);
        $this->assertNotFalse($pair);
        openssl_pkey_export($pair, $key);
        $this->assertIsString($key);
        app(Settings::class)->save([Settings::SEARCH_EMAIL => 'site@example.iam.gserviceaccount.com', Settings::SEARCH_KEY => $key, Settings::SEARCH_SITE => 'sc-domain:example.com']);
        Http::fake(function (Request $request) {
            $row = static fn (string $name): array => ['keys' => [$name], 'clicks' => 5, 'impressions' => 80, 'position' => 6.04];

            return match (true) {
                $request->url() === self::FIGURES => Http::response(['ok' => true]),
                str_contains($request->url(), 'oauth2') => Http::response(['access_token' => 'token']),
                $this->google !== 200 => Http::response([], $this->google),
                ($request['dimensions'] ?? null) === ['query'] => Http::response(['rows' => array_map($row, array_map(static fn (int $n): string => "beregening {$n}", range(1, 40)))]),
                default => Http::response([]),
            };
        });
        $this->forward();
        $this->google = 200;
        $this->travel(61)->minutes();
        $this->forward();

        $sent = Http::recorded(static fn (Request $request): bool => $request->url() === self::FIGURES)->map(static fn (array $pair): mixed => $pair[0]['search'])->values();
        $this->assertNull($sent[0]);
        $this->assertSame(['from', 'until', 'now', 'before', 'queries', 'pages'], array_keys((array) $sent[1]));
        $this->assertCount(25, (array) data_get($sent[1], 'queries'));
        $this->assertSame(['name' => 'beregening 1', 'clicks' => 5, 'impressions' => 80, 'position' => 6.0], data_get($sent[1], 'queries.0'));
    }

    public function test_a_hub_that_fails_stops_nothing_and_is_not_asked_again_at_once(): void
    {
        $this->connect();
        $asked = 0;
        Http::fake(static function () use (&$asked): never {
            $asked++;

            throw new ConnectionException('No answer.');
        });
        $this->forward();
        $this->forward();
        $this->assertSame(1, $asked);
        $this->travel(61)->minutes();
        $this->forward();
        $this->assertSame(2, $asked);
    }

    private function connect(): void
    {
        app(Settings::class)->save([Settings::HUB_ADDRESS => 'https://hub.example.com'.Hub::PATH, Settings::HUB_TOKEN => str_repeat('a', 64), Settings::HUB_SINCE => now()->toIso8601String()]);
    }

    private function forward(): void
    {
        $this->assertSame(0, Artisan::call('aanvragen:doorsturen'));
    }
}
