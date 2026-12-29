<?php

namespace App\Domains\SearchConsole;

use App\Domains\Site\SitemapController;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Which pages are in the index of Google. That is one question per page, so it goes in small groups: by itself
 * (UpdateCommand) or when the user asks. The answers are kept until the next time.
 *
 * @phpstan-type Status array{indexed: bool, state: string, crawled: string|null, checkedAt: int}
 */
final readonly class IndexStatus
{
    /** Google takes 600 a minute and 2000 a day, and a group has to be ready within the minute that nginx waits. */
    private const int GROUP = 10;

    /** An answer of the last twelve hours is not asked for again, so about 240 questions a day. */
    private const int FRESH = 43200;

    public function __construct(private SearchConsoleApi $google, private SearchPages $pages) {}

    /** @return array<string, Status> By the key of the page */
    public function known(): array
    {
        /** @var array<string, Status> $known */
        $known = Cache::get($this->name(), []);

        return $known;
    }

    /**
     * Asks for the next group. One at a time: the screen and the background can do this together.
     *
     * @return int How many are left
     *
     * @throws SearchConsoleFailed
     */
    public function next(): int
    {
        $lock = Cache::lock($this->name().'.lock', 60);
        try {
            $lock->block(20);
        } catch (LockTimeoutException) {
            throw new SearchConsoleFailed('De controle loopt al op de achtergrond. Kijk over een paar minuten nog eens.');
        }
        try {
            return $this->ask();
        } finally {
            $lock->release();
        }
    }

    /** @throws SearchConsoleFailed */
    private function ask(): int
    {
        $pages = $this->pages->all();
        $known = array_intersect_key($this->known(), $pages);
        $old = array_filter($pages, static fn (string $key): bool => ($known[$key]['checkedAt'] ?? 0) < time() - self::FRESH, ARRAY_FILTER_USE_KEY);
        $answers = $old === [] ? [] : $this->google->inspect(array_map(
            fn (array $page): string => $this->address($page['path']),
            array_slice($old, 0, self::GROUP),
        ));

        foreach ($answers as $key => $answer) {
            $result = $answer['inspectionResult'] ?? null;
            $status = is_array($result) ? ($result['indexStatusResult'] ?? null) : null;
            $status = is_array($status) ? $status : [];
            $known[$key] = [
                'indexed' => ($status['verdict'] ?? null) === 'PASS',
                'state' => is_string($status['coverageState'] ?? null) ? $status['coverageState'] : 'Google geeft geen uitleg',
                'crawled' => SearchFigures::day($status['lastCrawlTime'] ?? null),
                'checkedAt' => time(),
            ];
        }
        Cache::forever($this->name(), $known);

        return count($old) - count($answers);
    }

    /** The address as in the sitemap. A property for only www does not take the one without. */
    private function address(string $path): string
    {
        $origin = str_starts_with($this->google->site(), 'https://www.') ? rtrim($this->google->site(), '/') : SitemapController::ORIGIN;

        return $origin.'/'.ltrim((string) preg_replace_callback('/[^\x21-\x7e]+/', static fn (array $match): string => rawurlencode($match[0]), $path), '/');
    }

    private function name(): string
    {
        return 'search-console.index.'.hash('xxh128', $this->google->site());
    }
}
