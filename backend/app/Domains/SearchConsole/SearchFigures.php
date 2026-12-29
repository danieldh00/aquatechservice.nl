<?php

namespace App\Domains\SearchConsole;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * How the site did in Google in the last four weeks, next to the four weeks before. Kept for six hours: Google itself
 * has new figures once a day.
 *
 * @phpstan-type Figures array{clicks: int, impressions: int, position: float}
 * @phpstan-type Report array{from: string, until: string, now: Figures, before: Figures, queries: list<array{name: string, clicks: int, impressions: int, position: float}>, pages: list<array{name: string, clicks: int, impressions: int, position: float}>, sitemaps: list<array{path: string, read: string|null, pending: bool, errors: int, warnings: int}>}
 */
final readonly class SearchFigures
{
    private const int DAYS = 28;

    /** The last days are not complete yet at Google. */
    private const int DELAY = 3;

    private const int SECONDS = 21600;

    public function __construct(private SearchConsoleApi $google) {}

    /**
     * @return Report
     *
     * @throws SearchConsoleFailed
     */
    public function report(): array
    {
        return Cache::remember($this->name(), self::SECONDS, $this->measure(...));
    }

    /** The next report asks Google again. */
    public function forget(): void
    {
        Cache::forget($this->name());
    }

    private function name(): string
    {
        return 'search-console.figures.'.hash('xxh128', $this->google->email().$this->google->site());
    }

    /** @return Report */
    private function measure(): array
    {
        // The days of Google are those of California.
        $until = CarbonImmutable::now('America/Los_Angeles')->subDays(self::DELAY);
        $from = $until->subDays(self::DAYS - 1);
        $period = ['startDate' => $from->toDateString(), 'endDate' => $until->toDateString()];
        $answers = $this->google->ask([
            'now' => $period,
            'before' => ['startDate' => $from->subDays(self::DAYS)->toDateString(), 'endDate' => $from->subDay()->toDateString()],
            'queries' => [...$period, 'dimensions' => ['query'], 'rowLimit' => 1000],
            'pages' => [...$period, 'dimensions' => ['page'], 'rowLimit' => 1000],
            'sitemaps' => null,
        ]);

        return [
            'from' => $from->format('d-m-Y'),
            'until' => $until->format('d-m-Y'),
            'now' => $this->total($answers['now']),
            'before' => $this->total($answers['before']),
            'queries' => $this->rows($answers['queries']),
            'pages' => $this->byPath($this->rows($answers['pages'])),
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
     * @return list<array{name: string, clicks: int, impressions: int, position: float}>
     */
    private function rows(array $answer): array
    {
        $rows = [];
        foreach (is_array($answer['rows'] ?? null) ? $answer['rows'] : [] as $row) {
            if (is_array($row)) {
                $name = is_array($row['keys'] ?? null) ? ($row['keys'][0] ?? '') : '';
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
     * @param  list<array{name: string, clicks: int, impressions: int, position: float}>  $rows
     * @return list<array{name: string, clicks: int, impressions: int, position: float}>
     */
    private function byPath(array $rows): array
    {
        $pages = [];
        foreach ($rows as $row) {
            if (! in_array(parse_url($row['name'], PHP_URL_HOST), (array) config('site.hosts'), true)) {
                continue;
            }
            $key = SearchPages::key((string) parse_url($row['name'], PHP_URL_PATH));
            $page = $pages[$key] ?? ['name' => $key, 'clicks' => 0, 'impressions' => 0, 'position' => 0.0];
            $seen = $page['impressions'] + $row['impressions'];
            $pages[$key] = [
                'name' => $key,
                'clicks' => $page['clicks'] + $row['clicks'],
                'impressions' => $seen,
                'position' => $seen === 0 ? $row['position'] : round(($page['position'] * $page['impressions'] + $row['position'] * $row['impressions']) / $seen, 1),
            ];
        }
        usort($pages, static fn (array $a, array $b): int => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);

        return $pages;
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
