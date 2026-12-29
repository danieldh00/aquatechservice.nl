<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\User;
use App\Domains\Contact\MailQueue;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\LimitedConnection;
use App\Domains\Mail\MailFailed;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Connecting Microsoft 365 from its screen under Instellingen, which asks every few seconds whether it is done. */
final readonly class GraphSetupController
{
    public const string PATH = SettingsController::PATH.'/microsoft';

    public function __construct(private GraphSetup $setup) {}

    public function start(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['sender' => ['required', 'string', 'email:rfc,filter', 'max:255', 'regex:'.GraphSetup::PLAIN_ADDRESS], 'reach' => ['required', 'in:all,sender']], attributes: ['sender' => 'mailbox van de afzender', 'reach' => 'mag mailen vanuit']);
        try {
            return response()->json(['login' => $this->setup->start($user->id, $request->string('sender')->toString(), $request->input('reach') === 'sender')]);
        } catch (MailFailed $failed) {
            return response()->json(['error' => $failed->getMessage()]);
        }
    }

    public function finish(#[CurrentUser] User $user, MailQueue $queue, LimitedConnection $limited): JsonResponse
    {
        try {
            $done = $this->setup->finish($user->id);
            // Not while the new connection waits: the one of now has not changed then.
            if ($done && $limited->waiting() === null) {
                $queue->retryNow();
            }

            return response()->json(['done' => $done]);
        } catch (MailFailed $failed) {
            return response()->json(['error' => $failed->getMessage()]);
        }
    }

    public function cancel(#[CurrentUser] User $user): JsonResponse
    {
        $this->setup->cancel($user->id);

        return response()->json([]);
    }
}
