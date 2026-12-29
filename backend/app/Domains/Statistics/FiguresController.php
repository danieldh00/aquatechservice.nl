<?php

namespace App\Domains\Statistics;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All figures of the own count: per day, per page and per source. */
final class FiguresController
{
    public const string PATH = '/bezoekcijfers';

    public function __invoke(Request $request, Kpis $kpis): Response
    {
        $days = $request->integer('periode');

        return Inertia::render('VisitFiguresPage', [
            'periods' => array_keys(Kpis::PERIODS),
            'kpis' => $kpis->report(isset(Kpis::PERIODS[$days]) ? $days : Kpis::DEFAULT),
        ]);
    }
}
