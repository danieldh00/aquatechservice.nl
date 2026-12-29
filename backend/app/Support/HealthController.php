<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * For a monitor from outside: 200 with "ok", or 503 with what does not work. Anyone can ask, so the answer has no details and is
 * kept for a moment, and only one request at a time does the work.
 */
final class HealthController
{
    public const string PATH = '/health';

    /** Seconds. */
    private const int FRESH = 10;

    /** Seconds that others get the last answer while somebody finds out the next. */
    private const int KEPT = 120;

    public function __invoke(Health $health): JsonResponse
    {
        $kept = $this->kept();
        if ($kept !== null && $kept['at'] > time() - self::FRESH) {
            return $this->answer($kept['problems']);
        }
        $lock = Cache::lock('health', 60);
        if (! $lock->get()) {
            return $this->answer($kept['problems'] ?? ['controle']);
        }
        try {
            $problems = $health->problems();
            Cache::put('health', ['at' => time(), 'problems' => $problems], self::KEPT);
        } finally {
            $lock->release();
        }

        return $this->answer($problems);
    }

    /** @return array{at: int, problems: list<string>}|null */
    private function kept(): ?array
    {
        $kept = Cache::get('health');
        if (! is_array($kept) || ! is_int($kept['at'] ?? null) || ! is_array($kept['problems'] ?? null)) {
            return null;
        }

        return ['at' => $kept['at'], 'problems' => array_values(array_filter($kept['problems'], is_string(...)))];
    }

    /** @param  list<string>  $problems */
    private function answer(array $problems): JsonResponse
    {
        return response()->json(
            ['status' => $problems === [] ? 'ok' : 'storing', 'problems' => $problems],
            $problems === [] ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }
}
