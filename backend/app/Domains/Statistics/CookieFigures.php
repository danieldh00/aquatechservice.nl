<?php

namespace App\Domains\Statistics;

use Carbon\CarbonImmutable;

/** What visitors did with the cookie notice in a period of Kpis, next to the same number of days before. */
final class CookieFigures
{
    /** @return array<string, mixed> */
    public function report(int $days): array
    {
        $today = CarbonImmutable::now(PageView::ZONE)->startOfDay();
        $from = $today->subDays($days - 1);
        $before = $from->subDays($days);
        $since = CookieAnswer::query()->min('day');
        $since = is_string($since) ? $since : null;
        $counted = $this->perDay($before);
        $size = Kpis::PERIODS[$days] ?? 1;

        $bars = [];
        for ($start = 0; $start < $days; $start += $size) {
            $first = $from->addDays($start);
            $last = $first->addDays($size - 1);
            // Before the counting began there is nothing to show.
            if ($since !== null && $last->toDateString() >= $since) {
                $bars[] = ['from' => $first->format('d-m'), 'until' => $last->format('d-m'), ...$this->totals($counted, $first, $last)];
            }
        }

        return [
            'since' => $since === null ? null : CarbonImmutable::parse($since)->format('d-m-Y'),
            'now' => $this->totals($counted, $from, $today),
            // Null when that period was not counted as a whole.
            'before' => $since !== null && $since <= $before->toDateString() ? $this->totals($counted, $before, $from->subDay()) : null,
            'bars' => $bars,
        ];
    }

    /** @return array<string, array<string, int>> per day and event */
    private function perDay(CarbonImmutable $from): array
    {
        $days = [];
        foreach (CookieAnswer::query()->where('day', '>=', $from->toDateString())->get() as $row) {
            $days[$row->day][$row->event] = $row->times;
        }

        return $days;
    }

    /**
     * @param  array<string, array<string, int>>  $counted
     * @return array{shown: int, agreed: int, refused: int}
     */
    private function totals(array $counted, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $within = array_filter($counted, static fn (string $day): bool => $day >= $from->toDateString() && $day <= $until->toDateString(), ARRAY_FILTER_USE_KEY);
        $sum = static fn (CookieEvent $event): int => array_sum(array_column($within, $event->value));

        return ['shown' => $sum(CookieEvent::Shown), 'agreed' => $sum(CookieEvent::Agreed), 'refused' => $sum(CookieEvent::Refused)];
    }
}
