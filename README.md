# aquatechservice.nl

| Folder | What |
| --- | --- |
| `backend/` | The new site: Laravel 13, PHP 8.5 |
| `frontend/` | The pages and components of the new site: Vue 3, rendered on the server with Inertia SSR |
| `ops/` | The new site in Docker: PHP-FPM, SSR, nginx and PostgreSQL, each in its own container |
| `vps/` | Server scripts: the test site on apps01 and live on the VPS, see `vps/README.md`; site down: `docs/storing.md` |
| `old-site/` | The captured pages of the old site, which `npm run compare` puts next to the new ones, see `MISSING.md` |
| `css/`, `img/`, `pdf/`, `storage/`, `favicon.ico` | Files of the old site that the new site uses too |

## Status of the new site
All public pages are there, equal to the old ones, and come from PostgreSQL (`DatabasePages`). The migrations make the tables
and put in the content of the old CMS as it was on 2026-12-29 (`backend/database/content/site.json`).

The admin and the contact and quote forms are there too, see below.

The addresses are those of the old site and must stay that way, except that `/hvtberegening/` became `/beregening/` on 2026-12-30
(Daniël: HVT Beregening is called Aquatech Service now). The less obvious rules, with tests in `PagesTest` and `OldAddressTest`:
- The address of a location page follows from its name (`LocationAddress`): `hvtberegening_'t harde` is at `/beregening/t-harde`, with
  only small letters, digits and dashes. The names in the table keep `hvtberegening_`, because the previous version must work with the
  same table; the admin shows and takes `beregening_`. Do not rename them before the version from before the change cannot come back.
- `/hvtberegening/<text>` goes to the new address in one step (301, with everything after the `?`). It finds the first page that has the
  text in its name, as on the old site, and a page with exactly that name goes first. Without a match it goes to the homepage.
  These redirects stay: Google, advertisements and other sites link to them.
- Texts that still link to `/hvtberegening/` are shown with the new address (`OldLinks`); figures that were kept with an old address
  count for the new one.
- Capitals and accents do not matter after `/diensten/` and `/project/`. After `/beregening/` another spelling redirects to the address
  itself, and an unknown name is not found.
- An address with a slash at the end goes to the one without (301).

## The admin
On `/login`, with the screens and the addresses of the old CMS and the look of the Aquatech project. Make a user with
`php artisan cms:gebruiker <email> --naam=<name>` (in the `app` container); it prints the password once.
- `backend/app/Domains/Cms/Resources/`: one class per kind of content describes its list and form. `ResourceController` and the
  pages `ResourceIndex` and `ResourceForm` do the rest, so a new kind of content is one class and a line in the menu.
- `frontend/src/cms/`: its own Vite entry, so the public site loads nothing of it.
- Uploaded images are in `backend/storage/app/public/images`, on the volume `app`.
- The admin makes a photo at most 2000 pixels before it is uploaded (`shrink-photo.ts`), and the server takes out where and with which
  phone it was made (`App\Domains\Cms\PhotoMetadata`).
- Afbeeldingen (`ImagesController`) shows every photo of the site with the pages where a visitor sees it, those inside a text too, and
  takes the alt text of the ones in a text. That alt text goes in all texts of that page with this photo (`TextPhotos`).
- A photo in a text is always a file: the editor uploads one that is pasted, and a migration made files of those that the old CMS kept
  inside the text.
- The browser of the admin makes a WebP of every photo before the upload (`shrink-photo.ts`), lighter than what the SEO tips call heavy when that
  can be done; so the server never has to open a large photo. The button Lichter maken at Afbeeldingen does the same with a photo that is
  there already and shows the new file at every place (`LighterPhoto`). The original stays at its address and can be put back.
- Under Versie en updates (`App\Domains\Updates`) the server can be asked to look for a new version or to install it; how that
  works is in `vps/README.md`. Without `SITE_UPDATE_PATH`, as in development, the screen only says that it is not set up.

## Signing in with MFA
Everybody needs MFA (Daniël 2026-12-29): an authenticator app and eight recovery codes, as in the Aquatech Hub (`App\Domains\Cms\Mfa`).
- A user without it signs in with the password and then only gets to Mijn profiel, to set it up (`RequireMfa`). So nobody is
  locked out by an update, and a new user or a user from before MFA needs nothing else.
- Phone gone: a recovery code, each of them works once. Those gone too: a colleague takes MFA off under Gebruikers, or
  `cms:gebruiker <email>` on the server gives a new password and takes MFA off. Both also unlink a Microsoft account.
- Turning MFA on or changing the phone ends the other sessions and remembered browsers of that user (`RequireMfa`).
- An open session is not enough for what does lasting harm (`OwnerCheck`): changing how somebody signs in, who gets the requests of
  visitors, connecting Microsoft 365 and deleting for good. That takes the password and a code each time. Who got the requests until
  then hears about a change by mail. A new action of that kind uses it too, and goes in the list of `Abuse/OpenSessionTest`.
- A session ends after eight hours without a request (`config/session.php`). While a screen has something that is not saved, it asks
  `/sessie` every ten minutes, so it goes on; and saving after it ended keeps the text on the screen (`frontend/src/cms/unsaved.ts`).
- A code works once, and after five wrong ones that account waits five minutes and its user gets a mail (once a day). After 30 wrong
  codes of the app in a day only a recovery code works; those count per visitor, so nobody can keep the owner out. A new password clears it. Changing the phone or the codes, and changing
  another user, takes the password and a code.
- The secret is encrypted with the key of the app. With another key no code is right any more; use the command then.
- A version from before MFA asks only for the password.

## Signing in with Microsoft
A user links an account of our own Microsoft 365 under Mijn profiel, with the password and a code, and signs in with it from then on
(`App\Domains\Cms\MicrosoftLogin`, OpenID Connect). The password with a code keeps working, for when Microsoft is down.
- The link is the fixed ID of the account in our tenant (Daniël 2026-12-29: no other tenants). Never link by e-mail address: that can
  change hands, and it may differ from the address here.
- It uses the app registration of the mail. `GraphSetup` adds the addresses of this site and the claim `acct`, so a connection from before
  this needs "Opnieuw koppelen" once under Instellingen, Microsoft 365. Until then there is no button. The test
  site makes an app of its own, with its address in the name; until it is connected again it still uses the one of live.
- Signing in at Microsoft is enough (Daniël 2026-12-29): no code of the site, also when somebody was signed in at Microsoft already.
  So MFA must be required for all accounts in Microsoft 365: security defaults or Conditional Access. The site can not check that;
  Instellingen, Microsoft 365 tells how to. The claim `amr` is no proof for it: with security defaults Microsoft decides when to ask.
- Unknown and guest accounts are refused (claims `acct` and `idp`), and signing in never makes or links a user.
- An archived user loses the link.

## The archive
What is deleted in the admin goes to `/archief` first (`App\Domains\Cms\Archive`, soft deletes of Laravel): it is off the site at
once and can be put back with the same address, or be deleted for good. Nothing leaves the archive by itself.
- An address or e-mail address in the archive can be used again. Then the archived item only comes back once it is free.
- Photos go and come back with their service or project. The files stay until it is deleted for good, and an uploaded photo keeps
  working at its own address until then; the photo of a contact request is only for the admin.
- An archived user loses the password, so putting one back gives no access until somebody sets a new one.
- Never go back to a version from before the archive while something is in it: that version shows all of it on the site.
- A page that is online cannot be deleted, a draft of one can (under Concepten). The database refuses it for a page that is online too.
- A new kind of content needs `SoftDeletes`, the column `deleted_at` and a line in `Archive::KINDS`.

## Visits and requests
`App\Domains\Statistics` counts the visits itself, because Google Analytics misses everybody who refuses its cookies. The browser
tells the server which page it shows (`frontend/src/site/count-visit.ts`, `POST /bezoek`), as pages come from caches. There are no
cookies and no visitor numbers: `page_views` only has totals per day, page and kind of source, and it must stay that way, or
visitors have to be asked first. A visit is a page that was opened from outside the site. Left out are known bots, browsers with
the session cookie of the admin, and the company's own addresses (Instellingen, Statistieken; an IPv6 address stands for its /64). The
address of a visitor is only compared, never kept; nginx takes it from `Cf-Connecting-Ip`. `Kpis` puts the visits next to the new requests; imported requests of the old CMS do not count, and
a period is only compared with the one before when that was counted as a whole. All of it is on `/bezoekcijfers`. The dashboard only has
what matters now: three totals of the last four weeks, the newest requests and failed mails. Give other figures their own screen.

The same way it counts what visitors do with the cookie notice (`POST /keuze`, table `cookie_answers`): shown, once in a visit, accepted
and refused, as totals per day. A choice that is changed later with the link in the footer does not count. It is on `/bezoekcijfers` too.
And clicks on the phone number and on WhatsApp, in texts of the editor too (`frontend/src/site/count-contact.ts`, `POST /contactwijze`,
table `contact_clicks`): each counts once until the site is loaded again. A new count of this kind extends `DayTotal`.

Checks of the site by Claude or a script are not measured by any of it, nor by Clarity or Google Analytics (`frontend/src/site/test-visit.ts`):
an automatic browser (`navigator.webdriver`) never, any other one after opening its first page with `#niet-meten` behind the address.

The kind of source goes along with the contact form too, from the memory of the page, so that a request can come from an
advertisement. That is seen by the marks that Google and Microsoft put in the address (`gclid`, `gad_source`, `msclkid`) or by
`utm_medium=cpc`; only the campaign is kept, never the number of the click.

## Microsoft Clarity
`App\Domains\Clarity` shows on `/clarity-cijfers` where visitors get stuck. Clarity only hands out the last three days, ten times
a day, so `clarity:bijwerken` keeps the figures of a day in `clarity_days` every night. The token is under Instellingen, Microsoft
Clarity. Microsoft documents only a part of the answer: what is missing counts as zero and is named on the screen. Recordings and heatmaps
are only at Clarity itself. Clarity sees the visitors who agreed, so its numbers are lower than those on `/bezoekcijfers`.

## Structured data
`App\Domains\Site\StructuredData` puts the company and the page as JSON-LD (schema.org) in `<head>`, for search engines and AI
assistants. Only what a visitor reads on that same page, as Google asks: the facts of the footer everywhere, the opening hours on the
contact pages (read from the text in the admin, left out when it does not look like hours), the places on the location pages.

## The footer and the facts of the company
Phone, e-mail, address, KvK number, social media and the links of the footer are set under Instellingen, Footer en bedrijfsgegevens
(`CompanyForm`). `App\Domains\Site\CompanyDetails` gives them to every page, for the header, the footer, the contact block, the cookie
notice (its link to the privacy statement) and the structured data; a component gets them with `useCompany()`. What was never saved has
the value of the old site (`Settings::DEFAULTS`). An account without an address has no icon; the old site showed icons that led nowhere.
The services and locations in the footer come from their own tables, and the text of the contact page is a text of that page.

## SEO tips
`App\Domains\Seo` measures the stored content and shows on `/seo-tips`, and above the form of a page, service or project, what
can be better. `Check` has every check with its explanation and the page of Google it comes from; the limits of our own are in
`Rules` and are called "vuistregel" on the screen. The tips change nothing and never ask for another address or page name. The
outcome is kept in the page cache, so it is measured again after every change of the content. A field that a page newly shows also
goes in `ContentPages`; `SeoTest` fails when the two differ. After a change in `img/`, `pdf/` or `storage/`, update
`site-files.json` (the app container does not have those files).

A page whose name does not start with `beregening_` is on no list. The tip "Geen link naar deze pagina" has the buttons to put it on
the sitemap, at the address that already shows it, or to ignore it (`SitemapChoiceController`, `pages.on_sitemap`).

AI can write a proposal for the title, the description and alt texts (`SeoSuggester`), with the API of Anthropic and the key and
model from Instellingen, AI-voorstellen. At Afbeeldingen it does so for
one photo. Only when the user clicks, one at a time, at most 100 times a day, and kept for the same content. Only the stored content of
that one page goes to Anthropic, with its photos that need an alt text, never a contact request. The answer is untrusted text: it is cleaned, a
proposal with a number that is not on the page is dropped, and nothing is saved until the user saves the form.

For the searches of Google it does more, see below: then the searches and the texts of the services go along too.

## Google Search Console
`App\Domains\SearchConsole` shows on `/google-cijfers` how the site does in Google: searches, pages, the state of the sitemap and
which pages are in the index. The figures only need the scope `webmasters.readonly`. Google does not allow the sign-in with a code of
Microsoft 365 for this, so it works with the key of a service account: Instellingen, Google Search Console has the command that
makes it and takes the key file (kept encrypted). Google has refused the address of a new service account as a user since April
2026 ("email not found"), so the site proves itself: Koppelen asks the Site Verification API for a file name, `/google….html`
answers with it (`VerificationFileController`), and the account becomes an owner of `https://aquatechservice.nl/`. That works only
on the real site, and the file has to stay. When the owner did add the account to the domain property, it uses that. The figures are
kept for six hours. Every fifteen minutes the app container runs `search-console:bijwerken` (`UpdateCommand`, only on the real
site): it submits the sitemap when pages came or went, the only thing the site writes at Google, and asks per page whether it is in
the index, twice a day and far within the limit of Google of 2000 questions a day. A new property is empty for the first days.

Verbeteren at a search opens the form of the page about its place or subject (`SearchTargets`), also when Google shows another
one, so that the page that is there gets better instead of a new one; a search without a place goes to a general page or a
service, never to the page of a place, and has no link when none fits. There, and on the form of every page, service and project,
`PageSearches` lists the searches that belong to that page, with the words that are nowhere on it. AI can write a title, a
description and a new piece of text for them (`SeoSuggester::forSearches`), only with facts from that page and the services.
Strangers typed those searches, so they are material and never an instruction, and the answer is put in the form as plain text.
The browser cannot send searches of its own: only those that Google gave go to AI. A page from the page builder gets the text to
copy.

Instellingen, Werkgebied sets where the company works (`WorkArea`): kilometres around a place, with exceptions. Searches about a
place outside it do not count in the figures, on the forms or for AI, and the pages about those places are not in the list; the
site itself stays the same. The places come from `backend/resources/places.php`. A name that is not in there counts, and so do
names that are mostly an ordinary word (`WORDS`).

## The contact form
A sent form is kept in `contact_requests` first. Every half a minute the app container runs `aanvragen:mailen`, that mails what
waits (`MailQueue`) through Microsoft Graph (`GraphMailer`); never in the web request, where a slow Microsoft would hold a worker of
PHP. A mail that fails is tried again after 5 and 15 minutes, 1, 3, 6 and 12 hours and then every day, for two weeks, and at once
after a change of the settings or the connection. A process that is cut off means a later attempt, so the company can get a mail
twice but never not at all. The request stays in the admin with the reason, and a button there mails it again. The dashboard shows
how many were not mailed and why new ones will not be, also a month before the secret of Microsoft ends; `/health` says `mail` when
one waits for more than an hour. The photo is
on the private disk, only the admin shows it, and it goes away when the request is deleted for good. The visitor gets a
confirmation with only the text of the settings: anyone can fill in any address, so nothing of the form goes there.

The AquaTech Hub gets every request too, once it is connected under Instellingen, AquaTech Hub (`App\Domains\Contact\Hub`). That screen
tries the address and the token before it saves them. `aanvragen:doorsturen` runs every half a minute, apart from the mails, and passes
on what the Hub does not have yet (`HubQueue`), with the photo. When the Hub is away or restarts, requests wait here and go later: after
2, 5, 10 and 30 minutes and then every hour, for 45 days. The visitor notices nothing. Each request has its own key and the Hub takes a key
only once, so an attempt that was cut off gives no second request there. The request in the admin shows its number in the Hub or why it
is not there, and `/health` says `hub` when one waits for more than an hour; one that the Hub refuses is left out there. Requests from before the first connection are not
passed on, those from while it was turned off are, after a new connection.
The same command sends the figures of the site once an hour (`HubFigures`, Melding: TAK-0628): the reports of `Kpis`, the clicks on phone and
WhatsApp and those of Google, only totals. The Hub shows them and counts nothing itself. A new field goes in the Hub first: it refuses what it
does not know. When it fails, the next hour sends everything again; the log says so and nothing else depends on it.

The whole site moves into the Hub (Melding: TAK-0635, ADR 0196 there). `php artisan website:exporteren` (`App\Domains\Transfer`) writes the
content, images, settings, keys and figures for `website:inlezen` of the Hub, with a checksum per table that the Hub compares afterwards. It
only reads, and refuses a terminal because the keys are readable in it. Users and contact requests are not in it. A new table or column
goes in `TransferExport` too (`TransferExportTest`). The contact requests, archive and photos included, go in a step of their own:
`php artisan website:aanvragen-exporteren` for `website:aanvragen-inlezen` of the Hub. It gives a request without a key of the Hub one, so that
the Hub takes each request once, also when `aanvragen:doorsturen` sends it as well.

`ContactController` limits the forms per visitor and per hour, with a limit of their own for photos. An IPv6 connection counts as
one visitor (`VisitorNetwork`). nginx only lets large requests through at the addresses with uploads: a new screen with images
needs its address in `ops/docker/web/nginx.conf`, and `UploadAddressesTest` says so when it is missing.

Cloudflare Turnstile keeps programs out (`App\Domains\Contact\Turnstile`, `frontend/src/site/turnstile.ts`). It is off until its keys are
filled in under Instellingen, Cloudflare Turnstile. With wrong keys nobody could send the form, so that screen first tries them the way a
visitor does and only saves keys that work, per site. What to know:
- The script loads when somebody starts to fill in the form, not before, and shows nothing unless Cloudflare is in doubt. It is protection
  and sets no cookies as long as pre-clearance is off at Cloudflare, so it does not wait for the cookie notice.
- The server asks Cloudflare about every token, and also about a missing one. A clear no, another host or another form is refused, with
  a message that says to call. No answer from Cloudflare, or a secret that it no longer knows, lets the form through: no request is lost.
  That is logged and shown on the screen, and Cloudflare is not asked again for a minute, so that the visitors do not wait for it.
- Forms that are refused count for the limit of that visitor, not for the one of the whole site.
- The test keys of Cloudflare do not get through the check, because their answer has another host and no action.

Instead of the address field of the old site there are a postcode and house number (`AddressFields.vue`); `/contact/adres` gives the
street and town from the BAG, through PDOK without a key (`AddressLookup`, kept for a day). It is only a help: the server looks the
address up again when the form is sent and otherwise keeps what the visitor typed, so an unknown address or a PDOK that is down
never stops the form. The request still has one line with the address.

Recipients, sender, texts and the connection are in the admin under Instellingen, with a test mail. The connection takes one
sign-in at Microsoft with a code (`GraphSetup`, as in the Aquatech Hub): it makes the app registration, the permission Mail.Send and
a secret for 24 months. That permission is for every mailbox. For only the mailbox of the sender there is a second app with nothing in
Entra ID: with the same sign-in it gets the role Application Mail.Send in Exchange Online for that mailbox, through the beta of
Microsoft Graph. Exchange Online can take two hours to follow, and until then takes one mail and refuses the next. So that
connection waits (`LimitedConnection`): `aanvragen:mailen` sends test mails through it for a day at most, and the site changes
over after four in a row, a quarter of an hour apart. Until then it mails through the connection it had; when that one does not
mail, one test mail is enough. Mail.Send stays with the first app until somebody connects once more; the screen asks for it. When
the role cannot be made, the screen has the commands for PowerShell. A tenant where nobody changed Exchange Online before first
needs `Enable-OrganizationCustomization`, once; the screen says so. When Microsoft refuses the connection of now, the dashboard
and that screen say so until a mail goes out again (`Settings::REFUSED`).
Google Analytics and Microsoft Clarity are set there too, under Statistieken. They only
work on the hosts in `backend/config/site.php`, and only after the visitor agreed: `frontend/src/site/measuring.ts` holds what may
measure, `CookieNotice.vue` asks. A test address shows the notice but never measures. Clarity records visits; the contact form has
`data-clarity-mask`, so that it does not record what a visitor fills in.

Contactformulier has an import for the requests of the old CMS (`contact-import.ts`): the browser reads the file with all of
them and sends them one by one. Their old number (`old_id`) stops doubles, nothing is mailed, and a date that the old CMS did
not have stays unknown. The list deletes one request or all ticked ones. A new import does not bring a deleted one back, also
not when it is gone for good: `deleted_old_contact_requests` keeps its old number.

## Location pages in bulk
Under Pagina's, Bulk aanmaken copies one location page to many places at once (`App\Domains\Locations`, TAK-0575).
- `PlaceSwap` puts the new name in every text that a visitor or Google reads, and in the address. Links and names of files stay. So does
  the own place of the company: "uit Nunspeet", "Vanuit Nunspeet", "8072 GP Nunspeet". A name that is also a word (Huizen, huizen) is only
  replaced with its capital, except in the keywords. The preview is made by the same code and marks what changed and what stayed.
- `LocationCopies` takes the example as visitors see it, so with the blocks of the page builder when those are live. A place that has a
  page in any spelling ('t harde, 'tharde) is skipped; a page that is there is never changed.
- The copies are drafts (`pages.is_draft`). `Page::query()` never has a draft in it, so nothing of the site can show one; only the admin asks
  for `Page::withDrafts()`. Under Concepten they go online or to the archive, one or many at once; from the
  archive they come back as a draft. A page that is made by hand is online at once, as before.
- Never go back to a version from before the drafts while there are any, in the archive too: that version shows all of them on the site.

## The page builder
Next to the form of a page there is a page builder, taken over from the Aquatech webshop (Daniël 2026-12-29): blocks on the left, the
real page on the right to click and type in. Which of the two shows is a choice per page. Nothing changes for a visitor until somebody
publishes that page from the builder, and "Terug naar de gewone pagina" goes back.
- `App\Domains\Builder`: `Blocks` knows the kinds of blocks and cleans what comes in, `Html` keeps only what a text may have,
  `StartBlocks` turns an existing page into the same page in blocks, `Layouts` saves and publishes, `BuiltPage` makes what a visitor gets.
  Everything is in the table `page_layouts`: the draft, what is published, and the version before that.
- `frontend/src/components/PageBlocks.vue` draws the blocks with the components of the site, for visitors and in the editor
  (`frontend/src/cms/builder/`). `src/site/edit-context.ts` tells those components where a text can be typed; on the site it does nothing.
- A new kind of block: `Blocks::KINDS`, `BuiltPage`, `editor-blocks.ts` and `BlockBody.vue`. A test fails when the first and the third differ.
- The title of a page and its texts for search engines stay in the form, also for a page from the builder.
- It covers the pages with a fixed address and the locations, not a single service or project.
- A version from before the page builder shows the ordinary page again; what was made in the builder stays in the table.

## Page cache
`PageCache` keeps every finished public page of the sitemap, as a document and as an Inertia visit. A saved or deleted model of
`App\Domains\Site\Models` clears all of them, and so does a start of the container. A change straight in the database does not:
run `php artisan cache:clear pages`. The response header `X-Page-Cache` says `hit`, `miss` or `bypass`. The public site has no
session and no cookies; keep it that way, or the pages cannot be shared between visitors. Every fifteen minutes the app container
runs `cache:opruimen`, that removes the expired files of the file cache; Laravel does not do that itself.

## Scripts
Every page tells the browser which scripts belong to the site (`App\Http\Middleware\ScriptPolicy`), so nothing inside a text of the
admin runs as one. A new service with a script needs its address there, and a script of our own goes in `frontend/`, not in a template.
`npm run compare` also fails when the browser refuses something.

## Watching the site
`/health` (`App\Support\Health`) is for a monitor from outside: 200 with `{"status":"ok","problems":[]}`, or 503 with
`"status":"storing"` and what does not work: `database`, `pagina-opbouw` (the ssr container), `achtergrondtaken` (the rounds of
`entrypoint.sh`, more than an hour ago), `mail` (a request waits for more than an hour), `back-up` (the last night failed, or the last good
one is more than 28 hours old, by `backup.json` of the update script), `back-up-kopie` (the same age for the copy outside the server, when
that was ever set up) or `schijf` (less than 1 GB free). The pages come from a cache, so a check of the homepage alone does not notice
these. Look at the status or for `"status":"ok"`. The answer is kept for ten seconds. `/up` only says that PHP answers; the containers use
that one.

The status monitor in the dashboard of the owner sends a bearer token, made under Instellingen > Statusmonitor (`App\Domains\Monitor`).
Then `/health` always answers 200, in contract 1 of the Aquatech Hub: `status` (`ok`, `degraded`, or `down` for the database), `version`
and every part. `/health/logs` gives the last errors of the log, without private data (`UrgentLog`); an error that comes back five times
in ten minutes is one `critical` line, and the dashboard makes a task of that. The hash of the token and those lines are in
`storage/app/private/monitor`, not in the database, so that both work without it.

When the ssr container does not answer within four seconds the browser renders the page, with a line in the log, and the next ten
seconds nobody waits for it (`PageRenderer`). PHP-FPM stops a request after two minutes.

## Development
Needs PHP 8.5 (with `pdo_pgsql`), Composer, Node 24 and a PostgreSQL server with a role `app` that may make databases
(`DB_*` in `backend/.env`). The tests use a database of their own, `aquatechservice_test`.

```bash
cd backend && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate
cd ../frontend && npm ci && npm run build

# in two terminals, both in backend/
node bootstrap/ssr/ssr.mjs
PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload
```

The site is then on http://127.0.0.1:8000. For work on the Vue side, `npm run dev` in `frontend/` refreshes the browser by itself.

## Checks
- `backend/`: `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `php artisan test`
- `frontend/`: `npm run lint`, `npm run type-check`, `npm test`
- `npm run compare` in `frontend/`, with the site running: every page against the old one, in HTML and in screenshots, and what the old one did wrong on a phone
  (once `npx playwright install chromium`). The options are at the top of `scripts/compare.mjs`.
- `ops/smoke-test.sh`: builds the containers, starts them and asks for a few pages

## Containers
`ops/compose.yaml` publishes no ports: a tunnel in the network `edge` reaches `web` on port 8080. It needs `APP_URL` and
`SECRETS_DIR`, a folder with the files `app_key` and `db_password`, readable for the containers. `ops/compose.tunnel.yaml`
adds that tunnel. `vps/scripts/0007-nieuwe-site-apps01.sh` sets it all up on apps01, see `vps/README.md`.
