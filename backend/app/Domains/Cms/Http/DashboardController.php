<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\Resource;
use App\Domains\Statistics\Kpis;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(Request $request, Kpis $kpis): Response
    {
        $days = $request->integer('periode');

        return Inertia::render('DashboardPage', [
            'periods' => array_keys(Kpis::PERIODS),
            'kpis' => $kpis->report(isset(Kpis::PERIODS[$days]) ? $days : Kpis::DEFAULT),
            'tiles' => array_map(static fn (Resource $resource): array => [
                'label' => $resource->plural(),
                'path' => $resource->indexPath(),
                'count' => $resource->query()->count(),
            ], Resource::all()),
        ]);
    }
}
