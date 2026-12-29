<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The urgent lines of the log for the status monitor, in the same form as the Aquatech Hub gives them (contract 1). */
final class LogController
{
    public const string PATH = '/health/logs';

    private const int MOST = 100;

    public function __invoke(Request $request, MonitorToken $token, UrgentLog $log): JsonResponse|Response
    {
        $refused = $token->refuse($request);
        if ($refused !== null) {
            return $refused;
        }
        $asked = Validator::make($request->query(), [
            'min_level' => ['string', Rule::in(UrgentLog::LEVELS)],
            'cursor' => ['string', 'regex:/^\d{1,18}$/D'],
            'since_time' => ['string', 'date'],
            'limit' => ['integer', 'between:1,'.self::MOST],
        ]);
        if ($asked->fails()) {
            return response()->json(['errors' => $asked->errors()], 422, ['Cache-Control' => 'no-store']);
        }

        return response()->json(['contract' => HealthReport::CONTRACT, ...$log->read(
            $request->string('min_level', 'critical')->toString(),
            $request->has('cursor') ? $request->string('cursor')->toString() : null,
            $request->has('since_time') ? CarbonImmutable::parse($request->string('since_time')->toString()) : null,
            $request->integer('limit', self::MOST),
        )], 200, ['Cache-Control' => 'no-store']);
    }
}
