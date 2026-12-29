<?php

namespace App\Domains\Monitor;

use App\Domains\Cms\Http\SettingsController;
use App\Support\HealthController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/** The screen under Instellingen with the token for the status monitor. */
final readonly class TokenController
{
    public const string PATH = SettingsController::PATH.'/statusmonitor';

    public function __construct(private MonitorToken $token) {}

    public function show(): Response
    {
        return Inertia::render('MonitorPage', ['path' => self::PATH, 'exists' => $this->token->exists(), 'address' => url(HealthController::PATH)]);
    }

    /** As an answer of its own, so that the token is never in a session. */
    public function store(): JsonResponse
    {
        $token = $this->token->make();
        Log::info('A new token for the status monitor was made.', ['user' => auth()->id()]);

        return response()->json(['token' => $token], 200, ['Cache-Control' => 'no-store']);
    }

    public function destroy(): RedirectResponse
    {
        $this->token->remove();

        return back()->with('status', 'Het token is ingetrokken. De statusmonitor krijgt geen antwoord meer.');
    }
}
