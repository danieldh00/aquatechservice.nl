<?php

namespace App\Domains\Statistics;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The browser tells here that it shows the cookie notice and what the answer was (frontend/src/site/measuring.ts). */
final readonly class CookieController
{
    /** Without the word cookie: ad blockers stop such addresses. */
    public const string PATH = '/keuze';

    /** In a minute from one visitor. */
    private const int MAX_PER_VISITOR = 20;

    public function __construct(private Visitors $visitors) {}

    public function __invoke(Request $request): Response
    {
        if ($this->visitors->counts($request, 'cookie', self::MAX_PER_VISITOR)) {
            $event = CookieEvent::tryFrom($request->string('event')->toString());
            if ($event !== null) {
                CookieAnswer::add($event);
            }
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
