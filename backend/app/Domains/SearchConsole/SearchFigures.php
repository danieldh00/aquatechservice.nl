<?php

namespace App\Domains\SearchConsole;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * How the site did in Google in the last four weeks, next to the four weeks before. Kept for six hours: Google itself
 * has new figures once a day. Searches about places outside the WorkArea are taken out after that, so a change of the area shows at once.
 *
 * @phpstan-type Figures array{clicks: int, impressions: int, position: float}
 * @phpstan-type Row array{name: string, clicks: int, impressions: int, position: float}
 * @phpstan-type Report array{from: string, until: string, now: Figures, before: Figures, queries: list<Row>, pages: list<Row>, searches: array<string, list<Row>>, sitemaps: list<array{path: string, read: string|null, pending: bool, errors: int, warnings: int}>, area: string|null, outside: list<string>}
 * @phpstan-type Measured array{from: string, until: string, now: Figures, before: Figures, queries: list<Row>, queriesBefore: list<Row>, pages: list<Row>, searches: array<string, list<Row>>, sitemaps: list<array{path: string, read: string|null, pending: bool, errors: int, warnings: int}>}
 */
final readonly class SearchFigures
{
    private const int DAYS = 28;

    /** The last days are not complete yet at Google. */
    private const int DELAY = 3;

    private const int SECONDS = 21600;

    public function __construct(private SearchConsoleApi $google, private WorkArea $area) {}

    /**
     * @return Report
     *
     * @throws SearchConsoleFailed
     */
    public function report(): array
    {
        return $this->inside(Cache::remember($this->name(), self::SECONDS, $this->measure(...)));
    }

    /** The next report asks Google again. */
    public function forget(): void
    {
        Cache::forget($this->name());
    }

    private function name(): string
    {
        return 'search-console.figures-3.'.hash('xxh128', $this->google->email().$this->google->site());
    }

    /**
     * Without the searches about places outside the area, and without the pages about those places. Google does not tell every search, so what it
     * keeps to itself stays in the totals.
     *
     * @param  Measured  $report
     * @return Report
     */
    private function inside(array $report): array
    {
        ['queries' => $queries, 'queriesBefore' => $before] = $report;
        unset($report['queriesBefore']);
        $known = [];
        $isOutside = function (array $row) use (&$known): bool {
            /** @var Row $row */
            return $known["s{$row['name']}"] ??= $this->area->isOutside($row['name']);
        };
        $isInside = static fn (array $row): bool => ! $isOutside($row);
        $outside = array_values(array_filter($queries, $isOutside));

        $pages = [];
        foreach ($report['pages'] as $row) {
            if (! $this->area->isOutside(basename($row['name']))) {
                $figures = $this->without($row, array_filter($report['searches'][$row['name']] ?? [], $isOutside));
                if ($figures['impressions'] > 0) {
                    $pages[] = ['name' => $row['name'], ...$figures];
                }
            }
        }

        return [
            ...$report,
            'now' => $this->without($report['now'], $outside),
            'before' => $this->without($report['before'], array_filter($before, $isOutside)),
            'queries' => array_values(array_filter($queries, $isInside)),
            'pages' => self::sorted($pages),
            'searches' => array_map(static fn (array $rows): array => array_values(array_filter($rows, $isInside)), $report['searches']),
            'area' => $this->area->label(),
            'outside' => array_column($outside, 'name'),
        ];
    }

    /**
     * @param  Figures  $all
     * @param  array<Row>  $rows
     * @return Figures
     */
    private function without(array $all, array $rows): array
    {
        if ($rows === []) {
            return ['clicks' => $all['clicks'], 'impressions' => $all['impressions'], 'position' => $all['position']];
        }
        $left = max(0, $all['impressions'] - array_sum(array_column($rows, 'impressions')));
        $sum = $all['position'] * $all['impressions'] - array_sum(array_map(static fn (array $row): float => $row['position'] * $row['impressions'], $rows));

        return [
            'clicks' => max(0, $all['clicks'] - array_sum(array_column($rows, 'clicks'))),
            'impressions' => $left,
            // The first place is 1; rounded figures can come out just below it.
            'position' => $left === 0 ? 0.0 : max(1.0, round($sum / $left, 1)),
        ];
    }

    /** @return Measured */
    private function measure(): array
    {
        // The days of Google are those of California.
        $until = CarbonImmutable::now('America/Los_Angeles')->subDays(self::DELAY);
        $from = $until->subDays(self::DAYS - 1);
        $period = ['startDate' => $from->toDateString(), 'endDate' => $until->toDateString()];
        $before = ['startDate' => $from->subDays(self::DAYS)->toDateString(), 'endDate' => $from->subDay()->toDateString()];
        $answers = $this->google->ask([
            'now' => $period,
            'before' => $before,
            'queries' => [...$period, 'dimensions' => ['query'], 'rowLimit' => 1000],
            'queriesBefore' => [...$before, 'dimensions' => ['query'], 'rowLimit' => 1000],
            'pages' => [...$period, 'dimensions' => ['page'], 'rowLimit' => 1000],
            // Google answers with the most clicks first; a row more or less at the end does not matter.
            'pairs' => [...$period, 'dimensions' => ['page', 'query'], 'rowLimit' => 5000],
            'sitemaps' => null,
        ]);

        return [
            'from' => $from->format('d-m-Y'),
            'until' => $until->format('d-m-Y'),
            'now' => $this->total($answers['now']),
            'before' => $this->total($answers['before']),
            'queries' => self::sorted($this->rows($answers['queries'])),
            'queriesBefore' => $this->rows($answers['queriesBefore']),
            'pages' => $this->byPath($this->rows($answers['pages'])),
            'searches' => $this->searches($answers['pairs']),
            'sitemaps' => $this->sitemaps($answers['sitemaps']),
        ];
    }

    /**
     * @param  array<mixed>  $answer
     * @return Figures
     */
    private function total(array $answer): array
    {
        // No row at all when nobody saw the site.
        $row = $this->rows($answer)[0] ?? ['clicks' => 0, 'impressions' => 0, 'position' => 0.0];

        return ['clicks' => $row['clicks'], 'impressions' => $row['impressions'], 'position' => $row['position']];
    }

    /**
     * @param  array<mixed>  $answer
     * @param  int  $dimension  Which of the asked dimensions is the name
     * @return list<Row>
     */
    private function rows(array $answer, int $dimension = 0): array
    {
        $rows = [];
        foreach (is_array($answer['rows'] ?? null) ? $answer['rows'] : [] as $row) {
            if (is_array($row)) {
                $name = is_array($row['keys'] ?? null) ? ($row['keys'][$dimension] ?? '') : '';
                $rows[] = [
                    'name' => is_string($name) ? $name : '',
                    'clicks' => (int) $this->number($row['clicks'] ?? 0),
                    'impressions' => (int) $this->number($row['impressions'] ?? 0),
                    'position' => round($this->number($row['position'] ?? 0), 1),
                ];
            }
        }

        return $rows;
    }

    /**
     * One row per page: Google can know a page with and without www, http or capitals. Other hosts of the domain are left out.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private function byPath(array $rows): array
    {
        $pages = [];
        foreach ($rows as $row) {
            if (! in_array(parse_url($row['name'], PHP_URL_HOST), (array) config('site.hosts'), true)) {
                continue;
            }
            $key = SearchPages::key((string) parse_url($row['name'], PHP_URL_PATH));
            $pages[$key] = $this->together($pages[$key] ?? null, $key, $row);
        }

        return self::sorted(array_values($pages));
    }

    /**
     * The searches of each page, by SearchPages::key(). For the same reason as in byPath() a search can come more than once.
     *
     * @param  array<mixed>  $answer
     * @return array<string, list<Row>>
     */
    private function searches(array $answer): array
    {
        $searches = [];
        $names = array_column($this->rows($answer, 1), 'name');
        foreach ($this->rows($answer) as $number => $row) {
            $search = $names[$number];
            if ($search !== '' && in_array(parse_url($row['name'], PHP_URL_HOST), (array) config('site.hosts'), true)) {
                $page = SearchPages::key((string) parse_url($row['name'], PHP_URL_PATH));
                // The s keeps a search for a number a text.
                $searches[$page]["s{$search}"] = $this->together($searches[$page]["s{$search}"] ?? null, $search, $row);
            }
        }

        return array_map(fn (array $rows): array => self::sorted(array_values($rows)), $searches);
    }

    /**
     * @param  Row|null  $known
     * @param  Row  $row
     * @return Row
     */
    private function together(?array $known, string $name, array $row): array
    {
        $known ??= ['name' => $name, 'clicks' => 0, 'impressions' => 0, 'position' => 0.0];
        $seen = $known['impressions'] + $row['impressions'];

        return [
            'name' => $name,
            'clicks' => $known['clicks'] + $row['clicks'],
            'impressions' => $seen,
            'position' => $seen === 0 ? $row['position'] : round(($known['position'] * $known['impressions'] + $row['position'] * $row['impressions']) / $seen, 1),
        ];
    }

    /**
     * @template T of Row
     *
     * @param  list<T>  $rows
     * @return list<T> The most clicked first, then the most shown
     */
    public static function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);

        return $rows;
    }

    /**
     * @param  array<mixed>  $answer
     * @return list<array{path: string, read: string|null, pending: bool, errors: int, warnings: int}>
     */
    private function sitemaps(array $answer): array
    {
        $sitemaps = [];
        foreach (is_array($answer['sitemap'] ?? null) ? $answer['sitemap'] : [] as $sitemap) {
            if (is_array($sitemap) && is_string($sitemap['path'] ?? null)) {
                $sitemaps[] = [
                    'path' => $sitemap['path'],
                    'read' => self::day($sitemap['lastDownloaded'] ?? null),
                    'pending' => ($sitemap['isPending'] ?? false) === true,
                    'errors' => (int) $this->number($sitemap['errors'] ?? 0),
                    'warnings' => (int) $this->number($sitemap['warnings'] ?? 0),
                ];
            }
        }

        return $sitemaps;
    }

    /** A moment of Google as a day here, or null. */
    public static function day(mixed $moment): ?string
    {
        // Only the start: Google can give more decimals than PHP reads.
        return is_string($moment) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d/', $moment, $match) === 1
            ? CarbonImmutable::parse($match[0].'Z')->setTimezone('Europe/Amsterdam')->format('d-m-Y')
            : null;
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
