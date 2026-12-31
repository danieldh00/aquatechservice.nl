<?php

namespace App\Domains\Settings;

use App\Domains\Site\PageCache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** What can be set in the CMS. Everything is text; a name that was never saved has its default. */
final class Settings
{
    public const string RECIPIENTS = 'contact_recipients';

    public const string SUBJECT = 'contact_subject';

    public const string SEND_COPY = 'contact_send_copy';

    public const string COPY_SUBJECT = 'contact_copy_subject';

    public const string COPY_TEXT = 'contact_copy_text';

    /** Cloudflare Turnstile on the contact form: the public key and the secret one. */
    public const string TURNSTILE_KEY = 'turnstile_key';

    public const string TURNSTILE_SECRET = 'turnstile_secret';

    /** The AquaTech Hub that gets the requests too (App\Domains\Contact\Hub), and since when. */
    public const string HUB_ADDRESS = 'hub_address';

    public const string HUB_TOKEN = 'hub_token';

    public const string HUB_SINCE = 'hub_since';

    public const string TENANT_ID = 'graph_tenant_id';

    public const string CLIENT_ID = 'graph_client_id';

    public const string CLIENT_SECRET = 'graph_client_secret';

    /** The last day of the secret, as 2026-12-31; '' when it is not known. */
    public const string CLIENT_SECRET_UNTIL = 'graph_client_secret_until';

    /** The identity of the app in Entra ID, when it may only mail from the mailbox of the sender; '' when from every one. */
    public const string LIMITED_APP = 'graph_limited_app';

    /** A connection for one mailbox that does not work yet (App\Domains\Mail\LimitedConnection). */
    public const string WAITING_CONNECTION = 'graph_waiting_connection';

    /** '1' when the connection of before can still mail from more mailboxes than the one of now. */
    public const string OLD_PERMISSION = 'graph_old_permission';

    /** Why Microsoft does not let the site mail with the connection it has; '' when the last mail went out. */
    public const string REFUSED = 'graph_refused';

    /** Addresses of this site where Microsoft may send somebody back to after signing in, one per line. */
    public const string LOGIN_CALLBACKS = 'microsoft_login_callbacks';

    public const string SENDER = 'graph_sender';

    public const string ANALYTICS_ID = 'google_analytics_id';

    public const string CLARITY_ID = 'microsoft_clarity_id';

    /** Internet addresses of the company itself, one per line: their visits do not count (App\Domains\Statistics\OwnAddresses). */
    public const string OWN_ADDRESSES = 'own_addresses';

    /** Token to read the figures of Clarity. */
    public const string CLARITY_TOKEN = 'microsoft_clarity_token';

    /** Key for the API of Anthropic (Claude); '' when there are no AI suggestions. */
    public const string AI_KEY = 'ai_key';

    public const string AI_MODEL = 'ai_model';

    /** Address and private key of the service account that reads Google Search Console. */
    public const string SEARCH_EMAIL = 'search_console_email';

    public const string SEARCH_KEY = 'search_console_key';

    /** The property it reads; '' until that works. */
    public const string SEARCH_SITE = 'search_console_site';

    /** Name of the file on the site that proves to Google that the account belongs to it. Not a secret. */
    public const string SEARCH_FILE = 'search_console_file';

    /** Where the company works (App\Domains\SearchConsole\WorkArea): a place, the kilometres around it ('' for everywhere), and exceptions, one per line. */
    public const string WORK_FROM = 'work_area_from';

    public const string WORK_KM = 'work_area_km';

    public const string WORK_ALSO = 'work_area_also';

    public const string WORK_NOT = 'work_area_not';

    /** When the site updates by itself (App\Domains\Updates\UpdateWindow); the update script reads it from the database. */
    public const string UPDATE_WINDOW = 'update_window';

    /** What the header, the footer and the contact block show of the company (App\Domains\Site\CompanyDetails). */
    public const string PHONE = 'company_phone';

    public const string EMAIL = 'company_email';

    public const string STREET = 'company_street';

    public const string POSTCODE = 'company_postcode';

    public const string CITY = 'company_city';

    public const string KVK = 'company_kvk';

    /** Addresses of the accounts, and a phone number for WhatsApp; '' for none. */
    public const string INSTAGRAM = 'social_instagram';

    public const string FACEBOOK = 'social_facebook';

    public const string LINKEDIN = 'social_linkedin';

    public const string WHATSAPP = 'social_whatsapp';

    /** Links in the footer, one per line: "text | address". */
    public const string FOOTER_PAGES = 'footer_pages';

    public const string FOOTER_DOCUMENTS = 'footer_documents';

    private const array DEFAULTS = [
        self::SUBJECT => 'Nieuwe aanvraag via aquatechservice.nl',
        self::SEND_COPY => '1',
        self::COPY_SUBJECT => 'Uw aanvraag bij Aquatech Service',
        self::COPY_TEXT => 'Bedankt voor uw aanvraag. Wij nemen zo snel mogelijk contact met u op.',
        // The account of the old site.
        self::ANALYTICS_ID => 'G-2NH9WDVCWF',
        self::PHONE => '06-47212019',
        self::EMAIL => 'info@aquatechservice.nl',
        self::STREET => 'Oenenburgweg 218',
        self::POSTCODE => '8072 GP',
        self::CITY => 'Nunspeet',
        self::KVK => '88438252',
        self::WORK_FROM => 'Nunspeet',
        self::INSTAGRAM => 'https://www.instagram.com/hvtberegening/',
        self::FOOTER_PAGES => "Home | /\nOver ons | /over-ons\nDiensten | /diensten\nContact | /contact\nSitemap | /sitemap",
        self::FOOTER_DOCUMENTS => "Algemene voorwaarden | /pdf/algemene-voorwaarden-aquatech-service.pdf\nPrivacyverklaring | /pdf/privacyverklaring-aquatech-service.pdf",
    ];

    /** Never shown again after saving, and encrypted in the database. */
    public const array SECRETS = [self::CLIENT_SECRET, self::WAITING_CONNECTION, self::AI_KEY, self::SEARCH_KEY, self::CLARITY_TOKEN, self::TURNSTILE_SECRET, self::HUB_TOKEN];

    /** @var array<string, string>|null */
    private ?array $saved = null;

    public function get(string $name): string
    {
        $value = $this->saved()[$name] ?? null;
        if ($value === null) {
            return self::DEFAULTS[$name] ?? '';
        }
        if (! in_array($name, self::SECRETS, true) || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // Another APP_KEY, after a restore for example: the same as not set, so that the screen asks for it again.
            return '';
        }
    }

    /** @param  array<string, string>  $values */
    public function save(array $values): void
    {
        // All or nothing: half a connection does not mail.
        DB::transaction(static function () use ($values): void {
            foreach ($values as $name => $value) {
                $isSecret = in_array($name, self::SECRETS, true) && $value !== '';
                Setting::query()->updateOrCreate(['name' => $name], ['value' => $isSecret ? Crypt::encryptString($value) : $value]);
            }
        });
        $this->saved = null;
        PageCache::clear();
    }

    /** For a process that waited for another one. */
    public function reload(): void
    {
        $this->saved = null;
    }

    /** @return list<string> Addresses that get the requests of the contact form. */
    public function recipients(): array
    {
        return self::addresses($this->get(self::RECIPIENTS));
    }

    /** @return list<string> One per line, or with a comma or semicolon in between. */
    public static function addresses(string $text): array
    {
        return array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $text) ?: [], static fn (string $address): bool => $address !== '')));
    }

    /** @return array<string, string> */
    private function saved(): array
    {
        if ($this->saved === null) {
            $this->saved = [];
            foreach (Setting::query()->get() as $setting) {
                $this->saved[$setting->name] = $setting->value;
            }
        }

        return $this->saved;
    }
}
