<?php

namespace App\Domains\Clarity;

use App\Domains\Settings\Settings;
use App\Domains\Site\PageCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The Data Export API of Microsoft Clarity. It takes ten questions a day and answers with one total over the last one to
 * three days. Microsoft describes only a part of the answer; the other names come from people who use it. So parts that
 * are not there are skipped, and the screen says which.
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
     * How many sessions there were in the last three days: shows that a token works. A new project has none yet.
     *
     * @throws ClarityFailed
     */
    public function check(string $token): int
    {
        return (int) ($this->read($this->ask($token, ['numOfDays' => 3]))['rows'][ClarityDay::SITE]['sessions'] ?? 0);
    }

    /**
     * The last 24 hours, of the whole site and per page. `missing` has the parts that Clarity did not give, which are zero
     * in the rows.
     *
     * @return array{rows: array<string, array<string, int|float>>, missing: list<string>}
     *
     * @throws ClarityFailed
     */
    public function lastDay(): array
    {
        $token = $this->settings->get(Settings::CLARITY_TOKEN);
        $site = $this->read($this->ask($token, ['numOfDays' => 1]));
        $pages = $this->read($this->ask($token, ['numOfDays' => 1, 'dimension1' => 'URL']));
        unset($pages['rows'][ClarityDay::SITE]);
        // Without visits it is no surprise that there is nothing else.
        $isQuiet = ($site['rows'][ClarityDay::SITE]['sessions'] ?? 0) === 0
            && array_filter($site['missing'], static fn (string $part): bool => str_starts_with($part, 'Traffic')) === [];

        return [
            'rows' => $site['rows'] + [ClarityDay::SITE => self::nothing()] + $pages['rows'],
            'missing' => $isQuiet ? [] : array_values(array_unique([...$site['missing'], ...$pages['missing']])),
        ];
    }

    /**
     * @param  array<string, int|string>  $question
     * @return list<mixed>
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
            throw self::unknown($metrics);
        }

        return $metrics;
    }

    /**
     * Per path; without an address in the answer it is about the whole site. Parts that are new or not there are skipped.
     *
     * @param  list<mixed>  $metrics
     * @return array{rows: array<string, array<string, int|float>>, missing: list<string>}
     *
     * @throws ClarityFailed
     */
    private function read(array $metrics): array
    {
        $byName = [];
        foreach ($metrics as $metric) {
            $name = is_array($metric) ? ($metric['metricName'] ?? null) : null;
            if (is_string($name)) {
                $information = $metric['information'] ?? null;
                $byName[$name] = array_values(array_filter(is_array($information) ? $information : [], is_array(...)));
            }
        }
        // Without visits Clarity has nothing to tell; with other things in it, this is another answer than we know.
        if ($metrics !== [] && $byName === []) {
            throw self::unknown($metrics);
        }

        // Several addresses are one page: with a question mark after it, for example.
        $rows = [];
        $sessions = [];
        $missing = [];
        $read = function (string $metric, string $column, array $fields, callable $value) use ($byName, &$rows, &$missing): void {
            if (! isset($byName[$metric])) {
                $missing[] = $metric;
            }
            foreach ($byName[$metric] ?? [] as $row) {
                foreach ($fields as $field) {
                    if (is_string($field) && ! array_key_exists($field, $row)) {
                        $missing[] = "{$metric}.{$field}";
                    }
                }
                $path = $this->path(self::url($row));
                $rows[$path] ??= self::nothing();
                /** @var float|int $more */
                $more = $value($row);
                $rows[$path][$column] += $more;
            }
        };
        $read('Traffic', 'sessions', ['totalSessionCount'], static function (array $row) use (&$sessions): int {
            // Clarity counts the robots it recognised in the total.
            return $sessions[self::url($row)] = max(0, (int) (self::number($row, 'totalSessionCount') - self::number($row, 'totalBotSessionCount')));
        });
        $read('ScrollDepth', 'scroll', ['averageScrollDepth'], static function (array $row) use (&$sessions): float {
            return self::number($row, 'averageScrollDepth') * ($sessions[self::url($row)] ?? 0);
        });
        $read('EngagementTime', 'seconds', ['activeTime'], static fn (array $row): int => (int) self::number($row, 'activeTime'));
        foreach (self::TROUBLE as $column => $metric) {
            $read($metric, $column, ['sessionsCount', 'sessionsWithMetricPercentage'], static fn (array $row): int => (int) round(self::number($row, 'sessionsCount') * self::number($row, 'sessionsWithMetricPercentage') / 100));
        }

        return ['rows' => $rows, 'missing' => $metrics === [] ? [] : array_values(array_unique($missing))];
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
     * Counts are text in the answer and percentages are numbers; empty when there was nothing.
     *
     * @param  array<mixed>  $row
     */
    private static function number(array $row, string $name): float
    {
        $value = $row[$name] ?? null;

        return is_numeric($value) ? max(0.0, (float) $value) : 0.0;
    }

    /** With the names of the fields, so that we can see what changed, and never what is in them. */
    private static function unknown(mixed $answer): ClarityFailed
    {
        return new ClarityFailed('Clarity gaf een antwoord dat de website niet kent (status 200, vorm: '.self::shape($answer).').');
    }

    private static function shape(mixed $answer, int $depth = 0): string
    {
        if (! is_array($answer)) {
            return get_debug_type($answer);
        }
        if ($answer === [] || $depth > 3) {
            return '[]';
        }
        if (array_is_list($answer)) {
            return '['.self::shape($answer[0], $depth + 1).']';
        }
        $parts = [];
        foreach (array_slice($answer, 0, 12, true) as $name => $value) {
            // A name with other characters could be data, such as an address.
            $parts[] = (preg_match('/^[A-Za-z_]{1,40}$/D', (string) $name) === 1 ? $name : '?').': '.self::shape($value, $depth + 1);
        }

        return '{'.implode(', ', $parts).'}';
    }
}
