<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * The last errors of the log, for the status monitor of the owner, that makes a task of a critical one. A single error is not
 * critical; the same one five times in ten minutes is. In a file with a fixed size, so it also works when the database is down and
 * nobody can fill the disk with it.
 *
 * @phpstan-type Entry array{id: string, level: string, time: string, message: string, fingerprint: string, context?: array<string, int|string>}
 */
final class UrgentLog
{
    /** From low to high. */
    public const array LEVELS = ['error', 'critical', 'alert', 'emergency'];

    /** Kept of the errors, and as many of all that is higher: many errors never push out what is critical. */
    private const int KEPT = 100;

    private const int REPEATED = 5;

    /** Minutes. */
    private const int WINDOW = 10;

    private const int DAYS = 30;

    private const int LONGEST = 500;

    /** What does not leave the site: SQL, addresses on the internet and in mail, names of servers, keys, phone numbers, folders. */
    private const array HIDDEN = [
        '/\bSQL: .*$/s' => 'SQL: ***',
        '~\b[a-z][a-z0-9+.-]*://\S+~i' => '***',
        '/[^\s@<>"\']+@[^\s@<>"\']+/' => '***',
        '/\b(host|server|address)(:? )"?[^\s"]+/i' => '$1$2***',
        '/\b\d{1,3}(\.\d{1,3}){3}\b/' => '***',
        '~[\w+/=-]{32,}~' => '***',
        '/(?<![\w.+])(\+\d{1,3}|0)[\s\d()-]{8,}\d/' => '***',
        '~/(var|srv|tmp|run|home)/\S+~' => '***',
    ];

    /** Never fails: a log that cannot be kept may not stop a request. */
    public function record(MessageLogged $logged): void
    {
        if (! in_array($logged->level, self::LEVELS, true)) {
            return;
        }
        try {
            $failed = ($logged->context['exception'] ?? null) instanceof Throwable ? $logged->context['exception'] : null;
            $entry = [
                'level' => $logged->level,
                'message' => self::message((string) $logged->message, $failed),
                'fingerprint' => self::fingerprint((string) $logged->message, $failed),
                'context' => $failed === null ? [] : ['exception' => class_basename($failed)],
            ];
            $this->change(fn (array $entries): ?array => $this->add($entries, $entry));
        } catch (Throwable) {
            // The log itself already has it.
        }
    }

    /**
     * Oldest first, after the cursor or else from a moment.
     *
     * @return array{entries: list<Entry>, next_cursor: string|null}
     */
    public function read(string $level, ?string $cursor, ?CarbonImmutable $since, int $limit): array
    {
        $levels = array_slice(self::LEVELS, (int) array_search($level, self::LEVELS, true));
        $from = $cursor === null ? ($since?->getTimestampMs() ?? 0) - 1 : (int) $cursor;
        $found = array_slice(array_values(array_filter(
            self::decode((string) @file_get_contents($this->file())),
            static fn (array $entry): bool => in_array($entry['level'], $levels, true) && (int) $entry['id'] > $from,
        )), 0, $limit);

        return ['entries' => $found, 'next_cursor' => $found === [] ? $cursor : $found[count($found) - 1]['id']];
    }

    /**
     * @param  list<Entry>  $entries
     * @param  array{level: string, message: string, fingerprint: string, context: array<string, int|string>}  $new
     * @return list<Entry>|null Null when there is nothing to write.
     */
    private function add(array $entries, array $new): ?array
    {
        $start = now()->subMinutes(self::WINDOW)->getTimestampMs();
        $count = static fn (string $fingerprint): int => count(array_filter($entries, static fn (array $entry): bool => $entry['fingerprint'] === $fingerprint && (int) $entry['id'] >= $start));
        $before = $count($new['fingerprint']);
        if ($before >= self::REPEATED) {
            return null;
        }
        $entries[] = $this->entry($entries, $new);
        $repeated = "repeated.{$new['fingerprint']}";
        if ($new['level'] === 'error' && $before + 1 === self::REPEATED && $count($repeated) === 0) {
            $entries[] = $this->entry($entries, [
                'level' => 'critical',
                'message' => Str::limit(self::REPEATED.' times in '.self::WINDOW." minutes: {$new['message']}", self::LONGEST - 3),
                'fingerprint' => $repeated,
                'context' => [...$new['context'], 'count' => self::REPEATED, 'window_minutes' => self::WINDOW],
            ]);
        }

        $oldest = now()->subDays(self::DAYS)->getTimestampMs();
        $recent = array_filter($entries, static fn (array $entry): bool => (int) $entry['id'] >= $oldest);
        $errors = array_filter($recent, static fn (array $entry): bool => $entry['level'] === 'error');
        $higher = array_filter($recent, static fn (array $entry): bool => $entry['level'] !== 'error');
        $kept = [...array_slice($errors, -self::KEPT), ...array_slice($higher, -self::KEPT)];
        usort($kept, static fn (array $one, array $other): int => (int) $one['id'] <=> (int) $other['id']);

        return $kept;
    }

    /**
     * @param  list<Entry>  $entries
     * @param  array{level: string, message: string, fingerprint: string, context: array<string, int|string>}  $new
     * @return Entry
     */
    private function entry(array $entries, array $new): array
    {
        // The number is the time in milliseconds: it goes on rising when the file was lost.
        $last = $entries === [] ? 0 : (int) $entries[count($entries) - 1]['id'];
        $entry = ['id' => (string) max($last + 1, now()->getTimestampMs()), 'time' => now()->utc()->format('Y-m-d\TH:i:s\Z'), ...$new];
        if ($entry['context'] === []) {
            unset($entry['context']);
        }

        return $entry;
    }

    /** @param  callable(list<Entry>): (list<Entry>|null)  $change */
    private function change(callable $change): void
    {
        File::ensureDirectoryExists(dirname($this->file()));
        $lock = fopen("{$this->file()}.lock", 'c');
        if ($lock === false) {
            return;
        }
        try {
            // At most a twentieth of a second: with many errors at the same time a request may not queue here.
            for ($try = 1; ! flock($lock, LOCK_EX | LOCK_NB); $try++) {
                if ($try > 5) {
                    return;
                }
                usleep(10_000);
            }
            $entries = $change(self::decode((string) @file_get_contents($this->file())));
            if ($entries !== null) {
                // In one step, so nobody reads half a file.
                File::replace($this->file(), json_encode($entries, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 0600);
            }
        } finally {
            fclose($lock);
        }
    }

    /** @return list<Entry> Empty when the file is not whole. */
    private static function decode(string $json): array
    {
        $entries = json_decode($json, true);

        /** @var list<Entry> */
        return is_array($entries) ? $entries : [];
    }

    private static function message(string $message, ?Throwable $failed): string
    {
        // The database repeats what somebody filled in.
        $text = $failed instanceof QueryException ? "Database error {$failed->getCode()}" : $message;
        $text = str_replace(base_path().'/', '', mb_scrub($text));

        return Str::limit(trim((string) preg_replace(array_keys(self::HIDDEN), array_values(self::HIDDEN), $text)), self::LONGEST - 3);
    }

    /** The kind of problem and not this one time: where an exception was thrown, or else the text without its numbers. */
    private static function fingerprint(string $message, ?Throwable $failed): string
    {
        $kind = $failed === null
            ? (string) preg_replace('/\d+/', '#', $message)
            : $failed::class.str_replace(base_path(), '', $failed->getFile()).$failed->getLine();

        return ($failed === null ? 'log' : class_basename($failed)).'.'.substr(hash('sha256', $kind), 0, 12);
    }

    private function file(): string
    {
        return storage_path('app/private/monitor/urgent.json');
    }
}
