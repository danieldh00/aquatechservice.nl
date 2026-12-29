<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\ContactRequests;
use App\Domains\Contact\ContactRequest;
use App\Domains\Statistics\FiguresController;
use App\Domains\Statistics\Kpis;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** What matters now: a few figures, the newest requests and what went wrong. Everything else has a screen of its own. */
final class DashboardController
{
    private const int LATEST = 5;

    public function __invoke(Kpis $kpis, ContactRequests $requests): Response
    {
        $latest = $requests->query()->tap($requests->sort(...))->limit(self::LATEST)->get();

        return Inertia::render('DashboardPage', [
            'kpis' => Arr::only($kpis->report(Kpis::DEFAULT), ['days', 'since', 'now', 'before']),
            'figuresPath' => FiguresController::PATH,
            'requestsPath' => $requests->indexPath(),
            'latest' => $latest->map(static fn (ContactRequest $request): array => [
                'id' => $request->id,
                'cells' => Arr::only($requests->row($request), ['date', 'name', 'phone']),
                'editPath' => $requests->editPath($request->id),
                'destroyPath' => null,
            ]),
            'failedMails' => $requests->query()->whereNotNull('mail_error')->count(),
        ]);
    }
}
