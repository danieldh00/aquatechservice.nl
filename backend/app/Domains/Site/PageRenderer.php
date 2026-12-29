<?php

namespace App\Domains\Site;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Ssr\SsrErrorType;
use Inertia\Ssr\SsrRenderFailed;

/**
 * Watches the server that renders the pages. Without it the browser renders them, so the site keeps working, but nobody would
 * notice: a failure goes in the log. When it does not answer, the next pages do not wait for it for a moment.
 */
final class PageRenderer
{
    /** Seconds without asking it, after it did not answer. */
    private const int PAUSE = 10;

    public static function watch(): void
    {
        Event::listen(SsrRenderFailed::class, static function (SsrRenderFailed $failed): void {
            // Never the page itself: a screen of the admin has the data of visitors.
            Log::error('A page was not rendered on the server.', [
                'page' => $failed->component(),
                'type' => $failed->type->value,
                'error' => Str::limit($failed->error, 300),
            ]);
            if ($failed->type === SsrErrorType::Connection) {
                rescue(static fn (): bool => Cache::put(self::key(), true, self::PAUSE), report: false);
            }
        });
        Inertia::disableSsr(static fn (): bool => ! config()->boolean('inertia.ssr.enabled') || Cache::has(self::key()));
    }

    /** Per release: during an update each has a renderer of its own. */
    private static function key(): string
    {
        return 'renderer-pause.'.config()->string('app.release');
    }
}
