<?php

namespace App\Domains\Contact;

use App\Domains\SearchConsole\SearchConsoleApi;
use App\Domains\SearchConsole\SearchConsoleFailed;
use App\Domains\SearchConsole\SearchFigures;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\ContactClick;
use App\Domains\Statistics\ContactWay;
use App\Domains\Statistics\DayFigures;
use App\Domains\Statistics\Kpis;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The figures of this site for the Hub, once an hour: finished reports, so that both show the same number. Only totals, nothing about a
 * visitor. Nothing depends on it: without the Hub the screens here stay, and the next hour has everything again.
 *
 * @phpstan-import-type Row from SearchFigures
 */
final readonly class HubFigures
{
    public const string PATH = '/api/site-figures/aquatechservice';

    public const string NEXT = 'hub.figures';

    private const int SECONDS = 3600;

    /** Rows of each list of Google; the Hub shows them all. */
    private const int ROWS = 25;

    public function __construct(private Hub $hub, private Settings $settings, private Kpis $kpis, private DayFigures $totals, private SearchConsoleApi $google, private SearchFigures $search) {}

    /** After a new connection. */
    public function soon(): void
    {
        Cache::forget(self::NEXT);
    }

    public function sendWhenDue(): void
    {
        // Kept before the sending, so an error is not tried again every half a minute.
        if (! $this->hub->isOn() || ! Cache::add(self::NEXT, true, self::SECONDS)) {
            return;
        }
        $address = str_replace(Hub::PATH, self::PATH, $this->settings->get(Settings::HUB_ADDRESS));
        try {
            $status = Http::acceptJson()->withToken($this->settings->get(Settings::HUB_TOKEN))->connectTimeout(5)->timeout(20)->withoutRedirecting()
                ->put($address, ['visits' => $this->visits(), 'search' => $this->search()])->status();
        } catch (ConnectionException) {
            $status = 0;
        }
        if ($status !== 200) {
            Log::warning('The figures were not passed on to the Hub.', ['status' => $status]);
        }
    }

    /** @return array<int, array<string, mixed>> per period */
    private function visits(): array
    {
        $periods = [];
        foreach (array_keys(Kpis::PERIODS) as $days) {
            $report = $this->kpis->report($days);
            $before = $report['before'];
            $periods[$days] = [
                'from' => $report['from'],
                'until' => $report['until'],
                'since' => $report['since'],
                'bars' => $report['bars'],
                'pages' => $report['pages'],
                'sources' => $report['sources'],
                'now' => $report['since'] === null ? ['requests' => $report['now']['requests'], 'visits' => null, 'views' => null] : Arr::only($report['now'], ['requests', 'visits', 'views']),
                // Null is "not counted then", which is something else than zero.
                'before' => [
                    'requests' => $before['hasRequests'] ? $before['requests'] : null,
                    'visits' => $before['hasVisits'] ? $before['visits'] : null,
                    'views' => $before['hasVisits'] ? $before['views'] : null,
                ],
                'contact' => $this->totals->report(ContactClick::class, ContactWay::cases(), $days)['now'],
            ];
        }

        return $periods;
    }

    /** @return array<string, mixed>|null Null without an answer of Google; the Hub then keeps the last figures. */
    private function search(): ?array
    {
        if ($this->google->site() === '') {
            return null;
        }
        try {
            $report = $this->search->report();
        } catch (SearchConsoleFailed) {
            return null;
        }

        return [
            'from' => $report['from'],
            'until' => $report['until'],
            'now' => $report['now'],
            'before' => $report['before'],
            'queries' => self::rows($report['queries']),
            'pages' => self::rows($report['pages']),
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private static function rows(array $rows): array
    {
        $named = array_values(array_filter($rows, static fn (array $row): bool => $row['name'] !== ''));

        return array_map(static fn (array $row): array => [...$row, 'name' => mb_substr($row['name'], 0, 300)], array_slice($named, 0, self::ROWS));
    }
}
