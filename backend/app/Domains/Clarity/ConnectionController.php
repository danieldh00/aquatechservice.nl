<?php

namespace App\Domains\Clarity;

use App\Domains\Cms\Http\SettingsController;
use App\Domains\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** The screen under Instellingen with the token to read the figures of Clarity. */
final readonly class ConnectionController
{
    public const string PATH = SettingsController::PATH.'/clarity';

    public function __construct(private Settings $settings, private ClarityApi $clarity) {}

    public function show(): Response
    {
        return Inertia::render('ClarityConnectPage', [
            'path' => self::PATH,
            'figuresPath' => FiguresController::PATH,
            'measuringPath' => SettingsController::MEASURING,
            'connected' => $this->clarity->isReady(),
            'measures' => $this->settings->get(Settings::CLARITY_ID) !== '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:4000', 'regex:/^\s*[\w-]+\.[\w-]+\.[\w-]+\s*$/D']], attributes: ['token' => 'token']);
        $token = $request->string('token')->trim()->toString();
        try {
            $sessions = $this->clarity->check($token);
        } catch (ClarityFailed $failed) {
            return back()->withErrors(['token' => $failed->getMessage()]);
        }
        $this->settings->save([Settings::CLARITY_TOKEN => $token]);
        Cache::forget(UpdateCommand::ERROR);

        return back()->with('status', $sessions === 0
            ? 'Clarity is gekoppeld, maar heeft nog geen bezoeken gemeld. De eerste cijfers staan er na middernacht.'
            : "Clarity is gekoppeld en zag de laatste drie dagen {$sessions} bezoeken. De eerste cijfers staan er na middernacht.");
    }

    public function destroy(): RedirectResponse
    {
        $this->settings->save([Settings::CLARITY_TOKEN => '']);

        return back()->with('status', 'De koppeling met Clarity is verwijderd. De bewaarde cijfers blijven staan.');
    }
}
