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

    /** The property of the owner, with the most in it. The account only sees it when the owner added it as a user. */
    private const string DOMAIN = 'sc-domain:aquatechservice.nl';

    /** The property that the website makes itself otherwise. */
    private const string SITE = 'https://aquatechservice.nl/';

    /** For Google Cloud Shell: makes what the key needs, in a project of its own. A second run goes on with that project. */
    private const string COMMANDS = <<<'SH'
        P="$(gcloud projects list --filter='name="Aquatech zoekcijfers"' --format='value(projectId)' --limit=1)" &&
        { [ -n "$P" ] || { P="aquatech-zoek-$(date +%s)" && gcloud projects create "$P" --name="Aquatech zoekcijfers"; }; } &&
        gcloud services enable searchconsole.googleapis.com siteverification.googleapis.com --project="$P" &&
        S="website@$P.iam.gserviceaccount.com" &&
        { gcloud iam service-accounts describe "$S" --project="$P" >/dev/null 2>&1 ||
          { gcloud iam service-accounts create website --project="$P" && sleep 10; }; } &&
        gcloud iam service-accounts keys create sleutel.json --project="$P" --iam-account="$S" &&
        cloudshell download sleutel.json
        SH;

    public function __construct(private Settings $settings, private SearchConsoleApi $google) {}

    public function show(): Response
    {
        $email = $this->google->email();
        $project = preg_match('/@([a-z0-9-]+)\.iam\.gserviceaccount\.com$/D', $email, $match) === 1 ? '?project='.$match[1] : '';

        return Inertia::render('SearchConsolePage', [
            'path' => self::PATH,
            'figuresPath' => FiguresController::PATH,
            'commands' => self::COMMANDS,
            'enablePath' => 'https://console.cloud.google.com/apis/library/siteverification.googleapis.com'.$project,
            'email' => $email,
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
        $isSame = $email === $this->settings->get(Settings::SEARCH_EMAIL);
        $this->settings->save([
            Settings::SEARCH_EMAIL => $email, Settings::SEARCH_KEY => $key, Settings::SEARCH_SITE => '',
            Settings::SEARCH_FILE => $isSame ? $this->settings->get(Settings::SEARCH_FILE) : '',
        ]);

        return back()->with('status', 'De sleutel werkt en is opgeslagen.');
    }

    /** Takes the property of the owner when the account may read it, and otherwise proves that the site is ours. */
    public function connect(Request $request): RedirectResponse
    {
        try {
            $site = in_array(self::DOMAIN, $this->google->sites(), true) ? self::DOMAIN : self::SITE;
            if ($site === self::SITE) {
                // Google reads the file on the real site, which another server does not have.
                if (! in_array($request->getHost(), (array) config('site.hosts'), true)) {
                    return back()->withErrors(['site' => 'Koppelen kan alleen in het beheer van de echte site, aquatechservice.nl.']);
                }
                $this->google->own(self::SITE);
            }
        } catch (SearchConsoleFailed $failed) {
            return back()->withErrors(['site' => $failed->getMessage()]);
        }
        $this->settings->save([Settings::SEARCH_SITE => $site]);

        return back()->with('status', 'Google Search Console is gekoppeld.');
    }

    public function destroy(): RedirectResponse
    {
        $this->settings->save([Settings::SEARCH_EMAIL => '', Settings::SEARCH_KEY => '', Settings::SEARCH_SITE => '', Settings::SEARCH_FILE => '']);

        return back()->with('status', 'De koppeling met Search Console is verwijderd.');
    }
}
