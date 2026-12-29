<?php

namespace App\Domains\Clarity;

use App\Domains\Settings\Settings;
use App\Domains\Site\PageCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The Data Export API of Microsoft Clarity. It takes ten questions a day and answers with one total over the last one to
 * three days. Microsoft describes only a part of the answer; the other names come from people who use it, so an answer
 * without them is refused instead of read as zero.
 */
final readonly class ClarityApi
{
    private const string URL = 'https://www.clarity.ms/export-data/api/v1/project-live-insights';

    /** Name of the metric at Clarity, by our column: how many sessions had it. */
    private const array TROUBLE = [
        'dead_clicks' => 'DeadClickCount',
        'rage_clicks' => 'RageClickCount',
        'quick_backs' => 'QuickbackClick',
        'errors' => 'ScriptErrorCount',
    ];

    public function __construct(private Settings $settings, private PageCache $pages) {}

    public function isReady(): bool
    {
        return $this->settings->get(Settings::CLARITY_TOKEN) !== '';
    }

    /**
     * How many sessions there were in the last three days: shows that a token works.
     *
     * @throws ClarityFailed
     */
    public function check(string $token): int
    {
        return (int) ($this->rows($this->ask($token, ['numOfDays' => 3]))[ClarityDay::SITE]['sessions'] ?? 0);
    }

    /**
     * The last 24 hours, of the whole site and per page.
     *
     * @return array<string, array<string, int|float>>
     *
     * @throws ClarityFailed
     */
    public function lastDay(): array
    {
        $token = $this->settings->get(Settings::CLARITY_TOKEN);
        $site = $this->rows($this->ask($token, ['numOfDays' => 1]));
        $pages = $this->rows($this->ask($token, ['numOfDays' => 1, 'dimension1' => 'URL']));
        unset($pages[ClarityDay::SITE]);

        return $site + [ClarityDay::SITE => self::nothing()] + $pages;
    }

    /**
     * @param  array<string, int|string>  $question
     * @return list<array<mixed>>
     *
     * @throws ClarityFailed
     */
    private function ask(string $token, array $question): array
    {
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(30)->withoutRedirecting()->get(self::URL, $question);
        } catch (ConnectionException) {
            throw new ClarityFailed('Microsoft Clarity is niet bereikbaar. Probeer het later opnieuw.');
        }
        $status = $response->status();
        if ($status !== 200) {
            Log::warning('Microsoft Clarity refused a request.', ['status' => $status]);

            throw new ClarityFailed(match ($status) {
                401, 403 => 'Clarity weigert het token. Maak in Clarity een nieuw token en vul het hier in.',
                429 => 'Clarity geeft vandaag geen cijfers meer: het maximum van tien keer per dag is bereikt. Probeer het morgen opnieuw.',
                default => "Clarity gaf een fout ({$status}). Probeer het later opnieuw.",
            });
        }
        $metrics = $response->json();
        if (! is_array($metrics) || ! array_is_list($metrics)) {
            throw self::unknown();
        }

        return array_values(array_filter($metrics, is_array(...)));
    }

    /**
     * Per path; without an address in the answer it is about the whole site.
     *
     * @param  list<array<mixed>>  $metrics
     * @return array<string, array<string, int|float>>
     *
     * @throws ClarityFailed
     */
    private function rows(array $metrics): array
    {
        // Without visits Clarity has nothing to tell.
        if ($metrics === []) {
            return [];
        }
        $byName = [];
        foreach ($metrics as $metric) {
            $name = $metric['metricName'] ?? null;
            $information = $metric['information'] ?? null;
            if (is_string($name)) {
                $byName[$name] = array_values(array_filter(is_array($information) ? $information : [], is_array(...)));
            }
        }
        if (! isset($byName['Traffic'])) {
            throw self::unknown();
        }

        // Several addresses are one page: with a question mark after it, for example.
        $rows = [];
        $sessions = [];
        foreach ($byName['Traffic'] as $row) {
            // Clarity counts the robots it recognised in the total.
            $number = max(0, (int) (self::number($row, 'totalSessionCount') - self::number($row, 'totalBotSessionCount', 0)));
            $url = self::url($row);
            $sessions[$url] = $number;
            $path = $this->path($url);
            $rows[$path] ??= self::nothing();
            $rows[$path]['sessions'] += $number;
        }
        $add = function (string $metric, string $column, callable $value) use ($byName, $sessions, &$rows): void {
            foreach ($byName[$metric] ?? [] as $row) {
                $url = self::url($row);
                $path = $this->path($url);
                $rows[$path] ??= self::nothing();
                /** @var float|int $more */
                $more = $value($row, $sessions[$url] ?? 0);
                $rows[$path][$column] += $more;
            }
        };
        $add('ScrollDepth', 'scroll', static fn (array $row, int $number): float => self::number($row, 'averageScrollDepth') * $number);
        $add('EngagementTime', 'seconds', static fn (array $row): int => (int) self::number($row, 'activeTime'));
        foreach (self::TROUBLE as $column => $metric) {
            $add($metric, $column, static fn (array $row): int => (int) round(self::number($row, 'sessionsCount') * self::number($row, 'sessionsWithMetricPercentage') / 100));
        }

        return $rows;
    }

    /** @return array<string, int|float> */
    private static function nothing(): array
    {
        return ['sessions' => 0, 'scroll' => 0.0, 'seconds' => 0, 'dead_clicks' => 0, 'rage_clicks' => 0, 'quick_backs' => 0, 'errors' => 0];
    }

    /**
     * '' in an answer about the whole site.
     *
     * @param  array<mixed>  $row
     */
    private static function url(array $row): string
    {
        $url = $row['Url'] ?? $row['URL'] ?? null;

        return is_string($url) ? $url : '';
    }

    private function path(string $url): string
    {
        return $url === '' ? ClarityDay::SITE : $this->pages->knownPath((string) parse_url($url, PHP_URL_PATH));
    }

    /**
     * Counts are text in the answer and percentages are numbers.
     *
     * @param  array<mixed>  $row
     *
     * @throws ClarityFailed
     */
    private static function number(array $row, string $name, ?float $missing = null): float
    {
        $value = $row[$name] ?? $missing;
        if (! is_numeric($value)) {
            throw self::unknown();
        }

        return max(0.0, (float) $value);
    }

    private static function unknown(): ClarityFailed
    {
        return new ClarityFailed('Clarity gaf een antwoord dat de website niet kent. Waarschijnlijk heeft Microsoft iets veranderd.');
    }
}
