<?php

namespace App\Domains\Clarity;

use App\Domains\Statistics\PageView;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Runs every fifteen minutes in the app container (ops/docker/app/entrypoint.sh) and keeps the figures of a day in the
 * first round after midnight. Clarity answers over the last 24 hours, so later on the day the hours shift along.
 */
#[Signature('clarity:bijwerken')]
#[Description('Keeps the figures of Microsoft Clarity of yesterday')]
final class UpdateCommand extends Command
{
    /** What was wrong in the last round, for the screen; gone when it works again. */
    public const string ERROR = 'clarity.error';

    /** Every round takes two of the ten questions that Clarity answers per day. */
    private const int HOURS_BETWEEN = 6;

    public function handle(ClarityApi $clarity): int
    {
        $day = Date::now(PageView::ZONE)->subDay()->toDateString();
        if (! $clarity->isReady() || ClarityDay::query()->where('day', $day)->exists()
            || ! Cache::add('clarity.asked', true, now()->addHours(self::HOURS_BETWEEN))) {
            return self::SUCCESS;
        }
        try {
            ['rows' => $rows, 'missing' => $missing] = $clarity->lastDay();
        } catch (ClarityFailed $failed) {
            Cache::forever(self::ERROR, $failed->getMessage());
            $this->error($failed->getMessage());

            return self::FAILURE;
        }
        DB::transaction(static function () use ($day, $rows): void {
            foreach ($rows as $path => $row) {
                ClarityDay::query()->insert(['day' => $day, 'path' => $path, ...$row]);
            }
        });
        if ($missing === []) {
            Cache::forget(self::ERROR);
        } else {
            Cache::forever(self::ERROR, 'Clarity gaf niet alles. Wat ontbrak, telt hieronder als nul: '.implode(', ', $missing).'.');
        }
        $this->info("Cijfers van Clarity bewaard over {$day}.");

        return self::SUCCESS;
    }
}
