# Server scripts

- `0001` to `0006`: the old sites on a VPS, described from "VPS: Laravel + WordPress in Docker" on.
- `0007` and `0008`: the new site (`backend/`, `frontend/`, `ops/`) on apps01, started from the Proxmox host.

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
  tunnel with other addresses, such as the one of the Hub, is refused.
- **Updates.** `0008-nieuwe-site-bijwerken.sh` runs on apps01 every 15 minutes: it builds each new commit of the followed branch
  (`BRANCH` in `/opt/aquatechservice-site/.env`, default `main`), checks the pages and goes back to the previous version when
  they fail. By hand, on the host: `aquatechservice-site controleren` (only looks) and `aquatechservice-site bijwerken` (at once).
  `aquatechservice-site` is the copy of 0007 that it puts in `/usr/local/sbin`; running a newer 0007 replaces it.
- **Version numbers** go up by themselves: `VERSION` in the root holds the first two parts (`1.0`) and the last part counts the
  merges to `main` since that file last changed, so 1.0.12 is the twelfth. Put `1.1` or `2.0` in it for a bigger step; the count
  then starts at 0 again. What is from before the file is 0.0.x.
- **From the admin**, under Instellingen > "Versie en updates" (`/updates`): the running and the newest version, "Controleren", "Nu bijwerken" and
  the steps of the last update. apps01 writes `update/status/status.json` and `run.json`, which the app can only read. A button
  leaves an empty file `check` or `update` in `update/request/`; `aquatechservice-site-request.path` sees it and starts
  `0008 --requested`. Only the name of the file counts: the app cannot choose what is installed and never gets the Docker socket.
  Mounted by `ops/compose.update.yaml`. When a request stays: `systemctl status aquatechservice-site-request.path`.
- **Search engines.** nginx sends `X-Robots-Tag: noindex, nofollow` for every address except `aquatechservice.nl`.
- **Users of the admin.** `aquatechservice-site gebruiker <e-mail>` on the host makes a user or gives an existing one a new
  password. It shows the password once, on that terminal only.
- **Back-ups.** Every night at 02:40 the database and the uploaded files (images of the admin, photos of visitors), before every
  update the database, and by hand with `aquatechservice-site back-up`. They are in
  `/opt/aquatechservice-site/back-ups/<time>-<kind>`, which only root can read: they hold personal data. A file that did not change
  is a hard link and takes no extra room. Kept: 14 nightly, 10 before an update, 5 of the others, and nothing older than 30 days,
  also not one made by hand. An update does not go on without its back-up.
  They are on the disk of apps01, so keep the back-up of the VM itself. On another server they also need
  `/opt/aquatechservice-site/secrets/app_key`: the secret of the mail settings in the database is encrypted with it.
- **Putting one back.** `aquatechservice-site terugzetten <name>`: first backs up what is there, then replaces the database in one
  transaction and restarts the site, which migrates an older database. Files are added back; newer ones stay.
  Going back to the previous version after a failed update does not touch the database, so a migration has to work with the
  previous version too.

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
