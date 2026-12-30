<?php

namespace App\Domains\Statistics;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All figures of the own count: per day, per page and per source. */
final class FiguresController
{
    public const string PATH = '/bezoekcijfers';

    public function __invoke(Request $request, Kpis $kpis, DayFigures $totals): Response
    {
        $asked = $request->integer('periode');
        $days = isset(Kpis::PERIODS[$asked]) ? $asked : Kpis::DEFAULT;

        return Inertia::render('VisitFiguresPage', [
            'periods' => array_keys(Kpis::PERIODS),
            'kpis' => $kpis->report($days),
            'contact' => $totals->report(ContactClick::class, ContactWay::cases(), $days),
            'cookies' => $totals->report(CookieAnswer::class, CookieEvent::cases(), $days),
        ]);
    }
}
