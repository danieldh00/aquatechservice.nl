# Server scripts

- `0001` to `0006`: the old sites on a VPS, described from "VPS: Laravel + WordPress in Docker" on.
- `0007` and `0008`: the new site (`backend/`, `frontend/`, `ops/`) on apps01 (test) and on the VPS (live), started from the Proxmox host.
- `0009`: checks every known address from outside, for the switch of aquatechservice.nl to the new site.

# The new site on apps01

`0007-nieuwe-site-apps01.sh` sets up everything with one command, as root on the Proxmox host. It needs no checkout: download it
at a full commit SHA (never a branch) and run it. `--dry-run` shows the plan, `status` the state.

```
Cloudflare DNS -> own tunnel -> apps01: tunnel (cloudflared) -> web (nginx) -> app (PHP-FPM) -> db (PostgreSQL)
                                                                                            -> ssr (Node)
```

- **Separate containers on apps01, next to the Hub** (Daniël 2026-12-29, instead of a VM of its own). A compose project of its
  own, `aquatechservice-site`, with its own networks, volumes and secrets in `/opt/aquatechservice-site`. No ports on the host.
- **The Hub goes first.** Images are built in a separate builder with at most 1 GB of memory and 1 CPU. A build waits when less
  than 1.5 GB of memory is available, or when it would leave less than 20% of the disk free (the limit of the Hub for its own
  updates). The containers have memory limits and give way first. Nothing global is pruned: only images and cache of this site.
- **PostgreSQL has its own container**, on a network without a way out.
- **Tunnel.** `aquatechservice` in the Cloudflare dashboard, Networking > Tunnels, with the public hostname of the site ->
  `http://web:8080`. The script asks for its token, hidden; it goes to apps01 over stdin and is only stored there. A token of a
  tunnel with other addresses, such as the one of the Hub, is refused. Next to the test address only `aquatechservice.nl` and
  `www.aquatechservice.nl` may be on it.
- **Updates.** `0008-nieuwe-site-bijwerken.sh` runs on apps01 every 15 minutes: it builds each new commit of the followed branch
  and starts it as described below. The branch follows from the address and is not a setting: aquatechservice.nl gets `main`, where only
  releases come (`docs/pull-requests.md`), and any other address `develop`. It never goes back to a branch without the running version. By hand, on the host: `aquatechservice-site controleren` (only looks) and `aquatechservice-site bijwerken` (at once).
  `aquatechservice-site` is the copy of 0007 that it puts in `/usr/local/sbin`; running a newer 0007 replaces it.
- **Live only updates by itself at night** (Daniël 2026-12-29): between 02:00 and 05:00 Dutch time. The timer keeps looking every 15
  minutes, so the admin does show what waits. The time is on the screen "Versie en updates" (setting `update_window`); the test
  site has no window until somebody saves one. `bijwerken` and "Nu bijwerken" work at any time.
- **The site stays up during an update.** New `app` and `ssr` containers start next to the running ones, a web container that the
  tunnel cannot find asks for the pages and fills the page cache, and only when they are good the new `web` container starts. Then
  the old ones stop, after their running requests (at most 60 seconds). A version that does not work never gets a visitor. Good means: the
  homepage, the contact form and the quote form come from PHP, the database and the Vue server, and the real site is not hidden from
  search engines.
  This needs about 250 MB more memory for a minute. What it depends on:
  - A migration runs while the previous version still serves visitors, so it has to work with both: add in one version, remove what
    is no longer used in a later one.
  - `RELEASE` ties `web`, `app` and `ssr` of one release together (`ops/compose.yaml`); the volume `build` keeps the built files of
    earlier releases for 30 days, for pages that were open before the update.
  - The updater comes with the repository, so a change in 0008 itself works from the update after it. 0007 takes the newest 0008.
  - Measured with real containers and constant requests (2026-12-29): 17 seconds of errors per update before, none after.
- **What still interrupts.** Other settings or another image of `db` restart PostgreSQL: a second in which pages come from the cache
  and the contact form gives an error. A new major version of PostgreSQL is refused, it needs a plan of its own. A restart of the
  server or of Docker, and a new token of the tunnel, take the site down for a moment.
- **Version numbers** go up by themselves: `VERSION` in the root holds the first two parts (`1.0`) and the last part counts the
  merges to `main` (releases) since that file last changed, so 1.0.12 is the twelfth. The test site shows what is not released
  yet as 1.0.13-test.2: the second merge to `develop` after 1.0.12. Put `1.1` or `2.0` in it for a bigger step; the count
  then starts at 0 again. What is from before the file is 0.0.x.
- **From the admin**, under Instellingen > "Versie en updates" (`/updates`): the running and the newest version, "Controleren", "Nu bijwerken" and
  the steps of the last update. apps01 writes `update/status/status.json` and `run.json`, which the app can only read. A button
  leaves an empty file `check` or `update` in `update/request/`; `aquatechservice-site-request.path` sees it and starts
  `0008 --requested`. Only the name of the file counts: the app cannot choose what is installed and never gets the Docker socket.
  Mounted by `ops/compose.update.yaml`. When a request stays: `systemctl status aquatechservice-site-request.path`.
- **Security updates.** Once a week, in the first round in the window, 0008 builds the running version again with the packages of that week
  (`WEEK`, also in the Dockerfiles) and switches to it like to any other version. PHP and nginx themselves come with the images in the
  Dockerfiles, which are pinned: those need a pull request.
- **A container that hangs** is started again by the next round of the timer. The log of a container that goes away is kept in
  `/opt/aquatechservice-site/logs`: 14 days, at most 60 files, only for root.
- **The tunnel.** A new token is refused when its tunnel serves another address. A token that worked stays: when somebody adds a name to
  the tunnel later, 0008 only warns.
- **Search engines.** nginx sends `X-Robots-Tag: noindex, nofollow` for every address except `aquatechservice.nl`.
- **Users of the admin.** `aquatechservice-site gebruiker <e-mail>` on the host makes a user or gives an existing one a new
  password and takes MFA off: the way back in without phone and recovery codes. It shows the password once, on that terminal only.
- **Back-ups.** Every night at 01:40 the database and the uploaded files (images of the admin, photos of visitors), before every
  update the database, and by hand with `aquatechservice-site back-up`. They are in
  `/opt/aquatechservice-site/back-ups/<time>-<kind>`, which only root can read: they hold personal data. A file that did not change
  is a hard link and takes no extra room. Kept: 14 nightly, 10 before an update, 5 of the others, and nothing older than 30 days,
  also not one made by hand. An update does not go on without its back-up. A back-up that would leave less than 10% of the disk free is
  not made, and half a back-up is removed at once. `update/status/backup.json` tells the app when the last good one was.
  They are on the disk of apps01, so keep the back-up of the VM itself. On another server they also need
  `/opt/aquatechservice-site/secrets/app_key`: the secret of the mail settings in the database is encrypted with it.
- **Putting one back.** `aquatechservice-site terugzetten <name>`: first backs up what is there, then replaces the database in one
  transaction and starts new containers, which migrate an older database; the site stays up. Files are added back; newer ones stay.
  Requests that were deleted after the back-up are there again: delete them again, certainly when somebody asked for that.
  Going back to the previous version after a failed update does not touch the database, so a migration has to work with the
  previous version too.

## The live site on the VPS

Daniël, 2026-12-29: live runs on the VPS of Aquatechshop, apps01 stays the test site. Same stack and scripts, next to the shop and the
Hub there, with a tunnel of its own (`aquatechservice-live`). On the Proxmox host, `0007 --live` installs it and leaves the command
`aquatechservice-live` there, with the actions of `aquatechservice-site` and `overzetten`: that replaces the database, the uploaded files
and the key of the live site by those of apps01. After the switch the live site has requests of its own: do not use it any more.

## The switch of aquatechservice.nl

Only after Daniël's go. Canonical, sitemap, noindex, Analytics and the links in mails look at the address of the visitor.

The zone (read on 2026-12-29): same Cloudflare account as the tunnels, SSL strict, "Always Use HTTPS" on, no page rules and no
redirect, cache or other rules. http goes to https at Cloudflare; www answers by itself, without a redirect. Leave all of that.

Before:
1. Tunnel `aquatechservice-live` with `aquatechservice.nl` and `www.aquatechservice.nl` -> `http://web:8080`. It serves nobody yet,
   because DNS still points to the old hosting. The tunnel of the test site stays as it is.
2. `0007 --live --dry-run` shows whether the VPS has room (1.5 GB of memory available, and 20% of the disk free after 5 GB for the build);
   then `0007 --live`, and `aquatechservice-live overzetten` once Microsoft 365, the recipients and a test mail are fine on the test site.
3. Export the zone (Cloudflare, DNS > Records > Export) and keep the file outside the repository. The records of the root and `www`
   in it are the way back. Look for other names that point to the old hosting: they stop when it does.
4. `0009-omzetting-controleren.sh test` is good, and `aquatechservice-live status` says that the site answers.

The switch:
1. DNS: replace the A, AAAA or CNAME records of the root and `www` by a proxied CNAME to `<tunnel id>.cfargotunnel.com`. Nothing
   else: MX, TXT (SPF, DMARC), DKIM, autodiscover and all other records stay.
2. Purge the cache of the zone, so that no file of the old hosting stays.

After:
1. `0009-omzetting-controleren.sh nieuw`: every address on both hosts, http, noindex, canonical.
2. Send the form on the real address; the mail and the copy arrive, and the link in the mail opens the admin.
3. Mail in both directions with an address outside; a new export differs from the first one only in the root and `www`.
4. After the next quarter of an hour the site still answers (0008 has looked at the tunnel). Then Search Console: send the sitemap.

Back: put the old records of the root and `www` back and purge the cache; `0009-omzetting-controleren.sh oud` tells whether it worked.
The tunnel may stay. This only works while the old hosting is still there.

# VPS: Laravel + WordPress in Docker

Same pattern as the AquaTech app (Docker compose, Cloudflare tunnel, numbered idempotent scripts), but with MariaDB
because the old sites use MySQL. No ports are published; the VPS only needs outbound internet and SSH.

```
Cloudflare DNS -> tunnel (cloudflared) -> laravel-web (nginx) -> laravel (php-fpm) -> db (MariaDB)
                                       -> wordpress (apache+php)                  -> db
```

Everything per server lives in `/opt/aquatechservice` (`.env`, `secrets/`, `sites/<site>`, `back-ups/`). Nothing secret is in git.
Every script has `--dry-run`, is safe to run twice and logs in Dutch.

Only for the old sites: the rebuild in Laravel and Vue runs on PostgreSQL and has its own images and compose file in `ops/`.

## First setup (fresh Debian/Ubuntu VPS)

```bash
sudo git clone https://github.com/danieldh00/aquatechservice.nl.git /opt/aquatechservice/repo
cd /opt/aquatechservice/repo/vps/scripts
sudo ./0001-vps-voorbereiden.sh            # Docker, ufw (SSH only), timezone
sudo TUNNEL_TOKEN=<token> PHP_VERSION=8.3 ./0002-stack-aanmaken.sh --cron   # secrets, .env, build, start
```

Create the tunnel in Cloudflare Zero Trust > Networks > Tunnels and add public hostnames:
Laravel site -> `http://laravel-web:8080`, WordPress site -> `http://wordpress:80`.
Set `PHP_VERSION` to the PHP version of the old hosting (older code may not run on 8.3). `--cron` starts the Laravel scheduler.

## Restore a site when the export arrives

Per site: files, then database (one command), then configure. Dump formats: `.sql`, `.sql.gz`, `.bz2`, `.xz`, or `.zip` with one `.sql`.

```bash
# WordPress
sudo ./0003-bestanden-herstellen.sh --site wordpress --archive /root/wp-files.zip [--subdir httpdocs]
sudo ./0004-database-herstellen.sh  --site wordpress --dump /root/wp.sql.gz
sudo ./0005-site-configureren.sh    --site wordpress --old-url https://old.example --url https://new.example

# Laravel (the folder that holds artisan; copy APP_KEY from the old .env first)
sudo ./0003-bestanden-herstellen.sh --site laravel --archive /root/laravel.zip
sudo ./0004-database-herstellen.sh  --site laravel --dump /root/laravel.sql.gz
sudo ./0005-site-configureren.sh    --site laravel --url https://new.example --composer
```

Add `--dry-run` first: 0004 reads the dump and reports tables and what gets cleaned, without changing anything.

What 0004 does in one go: creates database and user, takes a safety dump when the database already has tables (needs `--yes`),
drops and recreates the database, imports the dump with `CREATE DATABASE`/`USE` lines, `DEFINER=` and MySQL 8 collations
fixed, verifies the tables, and puts the safety dump back if the import fails. Data (`INSERT` lines) is never rewritten.
The old folder from 0003 is moved to `back-ups/voor-herstel/`, not deleted.

## Back-ups

`sudo ./0006-back-up-plannen.sh` installs a nightly systemd timer (02:30) running `back-up.sh` (both databases as `.sql.gz`
that 0004 can restore directly, plus both site folders; keeps 14 days). Copy `back-ups/` off the VPS as well.

## Notes

- Images use tags (`MARIADB_VERSION`, `WORDPRESS_VERSION`, `CLOUDFLARED_VERSION`, `NGINX_VERSION` in `.env`); pin digests once versions are chosen.
- Not yet verified on a real VPS: only `bash -n`, `docker compose config` and `tests/0004.test.sh` (fake `docker`) ran. The first run of 0002 builds the Laravel image (needs internet).
- Mail: outbound port 25 is often blocked; use SMTP on 587 or Graph in the site config.
- Run tests: `sudo bash vps/tests/<number>.test.sh`.
