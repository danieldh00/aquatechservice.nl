<?php

namespace App\Domains\SearchConsole;

use App\Domains\Cms\Http\SettingsController;
use App\Domains\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/** The screen under Instellingen that connects Google Search Console: a key, and then the property it may read. */
final readonly class ConnectionController
{
    public const string PATH = SettingsController::PATH.'/search-console';

    /** The property to use, the one with the most in it first. */
    private const array SITES = ['sc-domain:aquatechservice.nl', 'https://aquatechservice.nl/', 'https://www.aquatechservice.nl/'];

    /** For Google Cloud Shell: makes what the key needs, in a project of its own. A second run goes on with that project. */
    private const string COMMANDS = <<<'SH'
        P="$(gcloud projects list --filter='name="Aquatech zoekcijfers"' --format='value(projectId)' --limit=1)" &&
        { [ -n "$P" ] || { P="aquatech-zoek-$(date +%s)" && gcloud projects create "$P" --name="Aquatech zoekcijfers"; }; } &&
        gcloud services enable searchconsole.googleapis.com --project="$P" &&
        S="website@$P.iam.gserviceaccount.com" &&
        { gcloud iam service-accounts describe "$S" --project="$P" >/dev/null 2>&1 ||
          { gcloud iam service-accounts create website --project="$P" && sleep 10; }; } &&
        gcloud iam service-accounts keys create sleutel.json --project="$P" --iam-account="$S" &&
        cloudshell download sleutel.json
        SH;

    public function __construct(private Settings $settings, private SearchConsoleApi $google) {}

    public function show(): Response
    {
        return Inertia::render('SearchConsolePage', [
            'path' => self::PATH,
            'figuresPath' => FiguresController::PATH,
            'commands' => self::COMMANDS,
            'email' => $this->google->email(),
            'site' => $this->google->site(),
        ]);
    }

    /** Takes the key file of Google. Only the address and the key are kept, not the file. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['key' => ['required', 'file', 'max:20']], attributes: ['key' => 'sleutelbestand']);
        $file = $request->file('key');
        $content = $file instanceof UploadedFile ? json_decode((string) $file->getContent(), true) : null;
        $email = is_array($content) ? ($content['client_email'] ?? null) : null;
        $key = is_array($content) ? ($content['private_key'] ?? null) : null;
        if (! is_string($email) || ! is_string($key)
            || preg_match('/^[a-z0-9-]+@[a-z0-9.-]+\.gserviceaccount\.com$/D', $email) !== 1
            || ! str_starts_with($key, '-----BEGIN PRIVATE KEY-----')) {
            return back()->withErrors(['key' => 'Dit is geen sleutelbestand van een serviceaccount van Google.']);
        }
        try {
            $this->google->check($email, $key);
        } catch (SearchConsoleFailed $failed) {
            return back()->withErrors(['key' => $failed->getMessage()]);
        }
        $this->settings->save([Settings::SEARCH_EMAIL => $email, Settings::SEARCH_KEY => $key, Settings::SEARCH_SITE => '']);

        return back()->with('status', 'De sleutel werkt en is opgeslagen.');
    }

    /** Looks for the site among the properties that the account may read. */
    public function connect(): RedirectResponse
    {
        try {
            $sites = $this->google->sites();
        } catch (SearchConsoleFailed $failed) {
            return back()->withErrors(['site' => $failed->getMessage()]);
        }
        $site = array_values(array_intersect(self::SITES, $sites))[0] ?? '';
        $this->settings->save([Settings::SEARCH_SITE => $site]);

        return $site === ''
            ? back()->withErrors(['site' => 'Het account van de website ziet aquatechservice.nl nog niet in Search Console. Net toegevoegd? Probeer het over een minuut opnieuw.'])
            : back()->with('status', 'Google Search Console is gekoppeld.');
    }

    public function destroy(): RedirectResponse
    {
        $this->settings->save([Settings::SEARCH_EMAIL => '', Settings::SEARCH_KEY => '', Settings::SEARCH_SITE => '']);

        return back()->with('status', 'De koppeling met Search Console is verwijderd.');
    }
}
