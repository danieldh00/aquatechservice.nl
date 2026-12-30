<?php

namespace App\Domains\Site;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The addresses under /hvtberegening/ from before the company was called Aquatech Service. Search engines, advertisements and other
 * sites link to them, so they go to the new address for good, in one step and with everything after the "?".
 */
final class OldAddressController
{
    /** Browsers may keep it, but not so long that a mistake cannot be repaired. */
    private const int SECONDS = 3600;

    public function __invoke(Request $request, DatabasePages $site): RedirectResponse
    {
        $new = $site->movedTo(trim($request->decodedPath(), '/'));
        // As it was sent, because advertisements measure with it.
        $question = strstr($request->getRequestUri(), '?') ?: '';

        // The old site sent unknown locations to the homepage.
        return $new === null
            ? new RedirectResponse("/{$question}", 302)
            : new RedirectResponse($new.$question, 301, ['Cache-Control' => 'public, max-age='.self::SECONDS]);
    }
}
