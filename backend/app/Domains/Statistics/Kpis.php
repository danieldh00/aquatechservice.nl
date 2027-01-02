<?php

namespace App\Domains\Statistics;

use App\Domains\Contact\ContactRequest;
use App\Domains\Site\LocationAddress;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures on /bezoekcijfers, with the totals also on the dashboard: new requests and visits, next to the same number of days before.
 *
 * @phpstan-type Totals array{requests: int, visits: int, views: int, rate: float|null}
 */
final class Kpis
{
    /** Days of a period and how many of them share a bar. Whole weeks, so that both periods have as many weekends. */
    public const array PERIODS = [7 => 1, 28 => 1, 91 => 7, 364 => 28];

    public const int DEFAULT = 28;

    private const int TOP = 10;

    /**
     * @return array{days: int, from: string, until: string, since: string|null, now: Totals, before: array{requests: int, visits: int, views: int, rate: float|null, hasRequests: bool, hasVisits: bool}, bars: list<array{from: string, until: string, requests: int|null, visits: int|null}>, pages: list<array{path: string, views: int, visits: int}>, sources: list<array{label: string, visits: int, requests: int}>}
     */
    public function report(int $days): array
    {
        $today = CarbonImmutable::now(PageView::ZONE)->startOfDay();
        $from = $today->subDays($days - 1);
        $before = $from->subDays($days);
        $requests = $this->requests($before);
        $views = $this->views($before);

        $counted = PageView::query()->min('day');
        $since = is_string($counted) ? $counted : null;
        $first = $this->requestQuery()->oldest()->first()?->created_at?->timezone(PageView::ZONE)->toDateString();
        // Before the first request or visit there was nothing to count: unknown, not zero.
        $requestsSince = min(array_filter([$first, $since]) ?: [$today->toDateString()]);

        return [
            'days' => $days,
            'from' => $from->format('d-m-Y'),
            'until' => $today->format('d-m-Y'),
            'since' => $since === null ? null : CarbonImmutable::parse($since)->format('d-m-Y'),
            'now' => $this->totals($requests, $views, $from, $today, $since),
            'before' => [
                ...$this->totals($requests, $views, $before, $from->subDay(), $since),
                'hasRequests' => $requestsSince <= $before->toDateString(),
                'hasVisits' => $since !== null && $since <= $before->toDateString(),
            ],
            'bars' => $this->bars($requests, $views, $from, $days, $requestsSince, $since),
            'pages' => $this->pages($from),
            'sources' => $this->sources($from),
        ];
    }

    /**
     * Requests of this site. Those of the old CMS have no date and did not come in here.
     *
     * @return Builder<ContactRequest>
     */
    private function requestQuery(): Builder
    {
        return ContactRequest::query()->whereNull('old_id')->whereNotNull('created_at');
    }

    /** @return array<string, int> per day */
    private function requests(CarbonImmutable $from): array
    {
        $days = [];
        foreach ($this->requestQuery()->where('created_at', '>=', $from->utc())->get(['created_at']) as $request) {
            $day = (string) $request->created_at?->timezone(PageView::ZONE)->toDateString();
            $days[$day] = ($days[$day] ?? 0) + 1;
        }

        return $days;
    }

    /** @return array<string, array{views: int, visits: int}> per day */
    private function views(CarbonImmutable $from): array
    {
        $days = [];
        foreach ($this->sums('day', $from)->orderBy('day')->get() as $row) {
            $days[$row->day] = ['views' => $row->views, 'visits' => $row->visits];
        }

        return $days;
    }

    /**
     * @param  array<string, int>  $requests
     * @param  array<string, array{views: int, visits: int}>  $views
     * @return Totals
     */
    private function totals(array $requests, array $views, CarbonImmutable $from, CarbonImmutable $until, ?string $since): array
    {
        $within = static fn (string $day): bool => $day >= $from->toDateString() && $day <= $until->toDateString();
        $requests = array_filter($requests, $within, ARRAY_FILTER_USE_KEY);
        $views = array_filter($views, $within, ARRAY_FILTER_USE_KEY);
        $visits = array_sum(array_column($views, 'visits'));
        // A request from before the counting has no visit to go with it.
        $counted = array_sum(array_filter($requests, static fn (string $day): bool => $since !== null && $day >= $since, ARRAY_FILTER_USE_KEY));

        return [
            'requests' => array_sum($requests),
            'visits' => $visits,
            'views' => array_sum(array_column($views, 'views')),
            'rate' => $visits === 0 ? null : min(1.0, $counted / $visits),
        ];
    }

    /**
     * @param  array<string, int>  $requests
     * @param  array<string, array{views: int, visits: int}>  $views
     * @return list<array{from: string, until: string, requests: int|null, visits: int|null}>
     */
    private function bars(array $requests, array $views, CarbonImmutable $from, int $days, string $requestsSince, ?string $since): array
    {
        $size = self::PERIODS[$days] ?? 1;
        $bars = [];
        for ($start = 0; $start < $days; $start += $size) {
            $first = $from->addDays($start);
            $last = $first->addDays($size - 1);
            $total = $this->totals($requests, $views, $first, $last, $since);
            $bars[] = [
                'from' => $first->format('d-m'),
                'until' => $last->format('d-m'),
                'requests' => $last->toDateString() < $requestsSince ? null : $total['requests'],
                'visits' => $since === null || $last->toDateString() < $since ? null : $total['visits'],
            ];
        }

        return $bars;
    }

    /** @return list<array{path: string, views: int, visits: int}> */
    private function pages(CarbonImmutable $from): array
    {
        $pages = [];
        // Only known addresses are counted, so there are never many. A page keeps the visits to its old address.
        foreach ($this->sums('path', $from)->get() as $row) {
            $path = LocationAddress::current($row->path);
            $page = $pages[$path] ?? ['path' => $path, 'views' => 0, 'visits' => 0];
            $pages[$path] = ['path' => $path, 'views' => $page['views'] + $row->views, 'visits' => $page['visits'] + $row->visits];
        }
        usort($pages, static fn (array $a, array $b): int => [$b['views'], $a['path']] <=> [$a['views'], $b['path']]);

        return array_slice($pages, 0, self::TOP);
    }

    /** @return list<array{label: string, visits: int, requests: int}> */
    private function sources(CarbonImmutable $from): array
    {
        $visits = [];
        foreach ($this->sums('source', $from)->where('source', '<>', '')->get() as $row) {
            $visits[$row->source] = $row->visits;
        }
        $requests = [];
        foreach ($this->requestQuery()->where('created_at', '>=', $from->utc())->get(['source']) as $request) {
            $source = $request->source ?? '';
            $requests[$source] = ($requests[$source] ?? 0) + 1;
        }

        $rows = [];
        foreach (array_keys($visits + $requests) as $source) {
            $rows[] = [
                // From before this was kept, or from a browser that did not tell.
                'label' => Source::tryFrom($source)?->label() ?? 'Niet bekend',
                'visits' => $visits[$source] ?? 0,
                'requests' => $requests[$source] ?? 0,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['visits'], $b['requests'], $a['label']] <=> [$a['visits'], $a['requests'], $b['label']]);

        return $rows;
    }

    /** @return Builder<PageView> */
    private function sums(string $per, CarbonImmutable $from): Builder
    {
        return PageView::query()->where('day', '>=', $from->toDateString())->groupBy($per)->select($per)
            ->selectRaw("sum(page_views.views)::int as views, coalesce(sum(page_views.views) filter (where source <> ''), 0)::int as visits");
    }
}
