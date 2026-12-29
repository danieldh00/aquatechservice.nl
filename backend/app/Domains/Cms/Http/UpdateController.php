<?php

namespace App\Domains\Cms\Http;

use App\Domains\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The screen Versie en updates, which asks for the state every few seconds while something is going on. */
final readonly class UpdateController
{
    public const string PATH = '/updates';

    public function __construct(private Updates $updates) {}

    public function show(): Response
    {
        return Inertia::render('UpdatesPage', ['path' => self::PATH, 'state' => $this->updates->state()]);
    }

    public function state(): JsonResponse
    {
        return response()->json($this->updates->state());
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['action' => ['required', Rule::in(Updates::ACTIONS)]]);
        if (! $this->updates->request($request->string('action')->toString())) {
            return response()->json(['error' => 'De server neemt geen verzoeken aan. Werk bij vanaf de Proxmox-host met aquatechservice-site bijwerken.']);
        }

        return response()->json($this->updates->state());
    }
}
