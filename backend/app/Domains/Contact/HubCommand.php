<?php

namespace App\Domains\Contact;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs every half a minute in the app container, apart from the mails: neither waits for the other. */
#[Signature('aanvragen:doorsturen')]
#[Description('Passes on the requests of the contact form and the figures to the Hub')]
final class HubCommand extends Command
{
    /** Seconds after which it leaves the rest to the next run. */
    private const int LIMIT = 300;

    public function handle(HubQueue $queue, Hub $hub, HubFigures $figures): int
    {
        $sent = 0;
        $end = now()->addSeconds(self::LIMIT);
        try {
            while (now()->isBefore($end) && ($request = $queue->take()) !== null) {
                try {
                    $hub->send($request);
                    $sent++;
                } catch (HubFailed $failed) {
                    $request->update(['hub_error' => $failed->getMessage()]);
                    Log::warning('A request was not passed on to the Hub.', ['request' => $request->id, 'error' => $failed->getMessage()]);
                    if ($failed->isDown) {
                        break;
                    }
                }
            }
        } catch (Throwable $stopped) {
            Log::error('Passing on the requests stopped.', ['error' => mb_substr($stopped->getMessage(), 0, 300)]);

            return self::FAILURE;
        }
        // After the requests, and whatever goes wrong with the figures is no reason to stop those.
        rescue($figures->sendWhenDue(...));
        if ($sent > 0) {
            $this->info("{$sent} doorgestuurd.");
        }

        return self::SUCCESS;
    }
}
