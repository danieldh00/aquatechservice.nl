<?php

namespace App\Domains\Statistics;

use BackedEnum;
use Carbon\CarbonImmutable;

/** The totals of a DayTotal in a period of Kpis, next to the same number of days before. */
final class DayFigures
{
    /**
     * @param  class-string<DayTotal>  $counted
     * @param  list<BackedEnum>  $events  Each is a column.
     * @return array<string, mixed>
     */
    public function report(string $counted, array $events, int $days): array
    {
        $today = CarbonImmutable::now(PageView::ZONE)->startOfDay();
        $from = $today->subDays($days - 1);
        $before = $from->subDays($days);
        $since = $counted::query()->min('day');
        $since = is_string($since) ? $since : null;
        $perDay = $this->perDay($counted, $before);
        $totals = fn (CarbonImmutable $first, CarbonImmutable $last): array => $this->totals($perDay, $events, $first, $last);
        $size = Kpis::PERIODS[$days] ?? 1;

        $bars = [];
        for ($start = 0; $start < $days; $start += $size) {
            $first = $from->addDays($start);
            $last = $first->addDays($size - 1);
            // Before the counting began there is nothing to show.
            if ($since !== null && $last->toDateString() >= $since) {
                $bars[] = ['from' => $first->format('d-m'), 'until' => $last->format('d-m'), ...$totals($first, $last)];
            }
        }

        return [
            'since' => $since === null ? null : CarbonImmutable::parse($since)->format('d-m-Y'),
            'now' => $totals($from, $today),
            // Null when that period was not counted as a whole.
            'before' => $since !== null && $since <= $before->toDateString() ? $totals($before, $from->subDay()) : null,
            'bars' => $bars,
        ];
    }

    /**
     * @param  class-string<DayTotal>  $counted
     * @return array<string, array<string, int>> per day and event
     */
    private function perDay(string $counted, CarbonImmutable $from): array
    {
        $days = [];
        foreach ($counted::query()->where('day', '>=', $from->toDateString())->get() as $row) {
            $days[$row->day][$row->event] = $row->times;
        }

        return $days;
    }

    /**
     * @param  array<string, array<string, int>>  $perDay
     * @param  list<BackedEnum>  $events
     * @return array<string, int>
     */
    private function totals(array $perDay, array $events, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $within = array_filter($perDay, static fn (string $day): bool => $day >= $from->toDateString() && $day <= $until->toDateString(), ARRAY_FILTER_USE_KEY);
        $totals = [];
        foreach ($events as $event) {
            $totals[(string) $event->value] = array_sum(array_column($within, $event->value));
        }

        return $totals;
    }
}
