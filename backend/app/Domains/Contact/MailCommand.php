<?php

namespace App\Domains\Contact;

use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\LimitedConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every half a minute in the app container (ops/docker/app/entrypoint.sh). Not in the web request: there a Microsoft that
 * answers slowly would hold one of the few workers of PHP.
 */
#[Signature('aanvragen:mailen')]
#[Description('Mails the requests of the contact form that are waiting')]
final class MailCommand extends Command
{
    /** Seconds after which it leaves the rest to the next run. */
    private const int LIMIT = 600;

    public function handle(MailQueue $queue, ContactMails $mails, LimitedConnection $connection, GraphSetup $setup): int
    {
        // A connection for one mailbox that waits for Exchange Online. What goes wrong there must not hold the requests.
        rescue(static function () use ($connection, $setup, $queue): void {
            $user = $connection->attempt();
            if ($user !== null) {
                $queue->retryNow();
                $setup->tidyUp($user);
            }
        });
        $sent = $failed = 0;
        $end = now()->addSeconds(self::LIMIT);
        try {
            while (now()->isBefore($end) && ($request = $queue->take()) !== null) {
                $mails->send($request) ? $sent++ : $failed++;
            }
        } catch (Throwable $stopped) {
            // Every half a minute, so one line instead of a whole trace.
            Log::error('Mailing the requests stopped.', ['error' => mb_substr($stopped->getMessage(), 0, 300)]);

            return self::FAILURE;
        }
        if ($sent + $failed > 0) {
            $this->info("{$sent} verstuurd, {$failed} mislukt.");
        }

        return self::SUCCESS;
    }
}
