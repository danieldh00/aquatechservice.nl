# Abuse and overload

Daniël, 2026-12-29: whatever touches signing in, forms, uploads, mail, the cache or the server is also tested for abuse and overload,
not only for normal use, before it is merged. And a large release gets a short audit of the whole first. The question is always the
same: what happens when somebody does this on purpose, ten thousand times, slowly, or with an account from before the change?

The repository is public. A weakness that is still open does not belong in a pull request, commit, test or document here: report it
in the project, and name it here only once the solution is live.

## In every pull request
| Subject | Question | Guarded by |
| --- | --- | --- |
| Public addresses | Is there a limit per visitor and one for everybody together? An IPv6 network is one visitor. | `Abuse/PublicSiteTest`: a new public address fails until it has a test there |
| Mail | Can a visitor choose the receiver as well as the text? Then the mail may only have fixed text. How many an hour? | `Abuse/PublicSiteTest` |
| Cache and disk | Is every part of a cache key from a known list? Does everything that a visitor makes the server keep have an end: a time, a number, a size? | `Abuse/PublicSiteTest`, `ops/smoke-test.sh` |
| Uploads and slow visitors | Can a slow visitor keep a PHP worker busy? Is there a maximum per request, per visitor and together? | `ops/smoke-test.sh`, `Cms/UploadAddressesTest` |
| Other services | What does a visitor notice when Microsoft, Google or PDOK is slow or gone? A time limit on every call. | a test with the change |
| Signing in | Do sessions and remembered browsers from before the change end? Can it be guessed, by one address or by many? | `Abuse/OldSessionsTest`: a new way to change how somebody signs in goes in its list; `Cms/EveryRouteTest` |
| An open session | Can somebody at a browser that was left open do lasting harm, or guess the password there? Does somebody else hear about it? | `Abuse/OpenSessionTest`: a new action that does lasting harm goes in its list |
| Containers | Does each have a limit on memory and log, and does the site survive many visitors at once? | `ops/smoke-test.sh` |

A new kind of abuse gets an automated test, in the same pull request as the solution, that fails without that solution (try it).
Keep them short: the general ones are in `backend/tests/Feature/Abuse/` (about 10 seconds) and at the end of `ops/smoke-test.sh`
(about 10 seconds). What cannot be tested automatically goes in the pull request text: what was tried and what happened.

## Before every release
Claude does these steps itself (Daniël 2026-12-29). A step that was not done or is not right means no release.

**In a sandbox**, with exactly the version that is released: the containers of `ops/compose.yaml` built from that commit, with a database,
accounts (`cms:gebruiker`) and test data of its own, and a headless browser. Never with real accounts, keys or requests of customers.
Start Chromium with `--no-proxy-server` and an address on localhost: through the proxy of a cloud session the name of the site is the live site.
1. Every changed screen, on a phone and on a wide screen, also with wrong and with empty input.
2. The contact form, with a photo. It arrives in the admin and in an imitation of the Hub, also when that was away at first,
   and the mails are right, with an imitation of Microsoft that keeps them.
3. When signing in changed: a browser that was signed in before the update, one with "Ingelogd blijven", a wrong code, a recovery code.
   So start with the version that is live now, and update.
4. Saving a page in the admin, and seeing it on the site.

**On the test site**, once it runs that version:
1. `node scripts/check-test-site.mjs`: what a script can ask. `scripts/release-gate.mjs` runs it again before it opens a release.
2. The changed public pages, in a browser.
3. What a sandbox cannot show and the release touches, such as a real mail or signing in at the real Microsoft tenant. Only when Claude
   cannot do that itself it goes to Daniël: as short a list as possible, with a link and what he should see.

Pass the commit with `--tested` only when both parts are done; the sandbox alone is not enough. Say with the question for approval what
was tested where.

## Short audit, before a large release
`release-gate.mjs` asks for it (`--audited`) with five or more visible changes, or with a change of the server, signing in, the
form, its mail or the page cache. Look at the whole, not at each pull request again:
1. Read the complete difference between `main` and the release next to the table above. What do two changes do together?
2. Follow one request through all layers: Cloudflare, nginx, PHP, cache, database, disk. Which limit holds where?
3. Try the changed parts on the test site as somebody who means harm. No load tests there: apps01 is shared. Use the local containers.
4. Is the way back clear: does the previous version still work with the new database?

Findings go to Daniël with the question for approval, the open ones too.
