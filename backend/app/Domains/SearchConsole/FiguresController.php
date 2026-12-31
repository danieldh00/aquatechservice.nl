<?php

namespace App\Domains\SearchConsole;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The figures of Google Search Console, with for every page the way to its form. */
final readonly class FiguresController
{
    public const string PATH = '/google-cijfers';

    public function __construct(private SearchConsoleApi $google, private SearchFigures $figures, private IndexStatus $index, private SearchPages $pages) {}

    public function show(): Response
    {
        $isConnected = $this->google->site() !== '';

        return Inertia::render('SearchFiguresPage', [
            'connectPath' => ConnectionController::PATH,
            'indexPath' => self::PATH.'/indexering',
            'connected' => $isConnected,
            'site' => $this->google->site(),
            'checked' => $isConnected ? $this->checked(...) : null,
            // After the page itself: Google takes a few seconds.
            'report' => $isConnected ? Inertia::defer($this->report(...)) : null,
            'pages' => $isConnected ? $this->pages(...) : [],
        ]);
    }

    /** The screen calls this until nothing is left. */
    public function index(): JsonResponse
    {
        try {
            return response()->json(['left' => $this->index->next()]);
        } catch (SearchConsoleFailed $failed) {
            return response()->json(['error' => $failed->getMessage()]);
        }
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        try {
            ['searches' => $searches] = $report = $this->figures->report();
            // The page to improve for a search: the one about its place, or else the one that Google shows most for it.
            $pages = $this->pages->all();
            $places = new PlaceMatch(array_keys($pages));
            $best = [];
            foreach (array_intersect_key($searches, $pages) as $page => $rows) {
                foreach ($rows as $row) {
                    if ($row['impressions'] > ($best["s{$row['name']}"]['impressions'] ?? -1)) {
                        $best["s{$row['name']}"] = ['page' => $page, 'impressions' => $row['impressions']];
                    }
                }
            }
            unset($report['searches']);

            return [...$report, 'queries' => array_map(static fn (array $row): array => [...$row, 'page' => $places->page($row['name']) ?? $best["s{$row['name']}"]['page'] ?? null], $report['queries'])];
        } catch (SearchConsoleFailed $failed) {
            return ['error' => $failed->getMessage()];
        }
    }

    /** When the index was last asked for, or null. */
    private function checked(): ?string
    {
        $times = array_column($this->index->known(), 'checkedAt');

        return $times === [] ? null : CarbonImmutable::createFromTimestamp(max($times), 'Europe/Amsterdam')->format('d-m-Y H:i');
    }

    /** @return list<array<string, mixed>> */
    private function pages(): array
    {
        $known = $this->index->known();
        $pages = [];
        foreach ($this->pages->all() as $key => $page) {
            $status = $known[$key] ?? null;
            $pages[] = [
                'key' => $key,
                'label' => $page['label'],
                'editPath' => $page['editPath'],
                'index' => $status === null ? null : ['indexed' => $status['indexed'], 'state' => $status['state'], 'crawled' => $status['crawled']],
            ];
        }

        return $pages;
    }
}
