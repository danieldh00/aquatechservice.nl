# Server scripts

- `0001` to `0006`: the old sites on a VPS, described from "VPS: Laravel + WordPress in Docker" on.
- `0007` and `0008`: the new site (`backend/`, `frontend/`, `ops/`) on the Proxmox host.

# The new site on Proxmox

`0007-proxmox-site-vm.sh` sets up everything with one command, as root on the Proxmox host. It needs no checkout: download it
at a full commit SHA (never a branch) and run it. `--dry-run` shows the plan, `status` the state.

```
Cloudflare DNS -> own tunnel -> VM aquatechservice01 -> tunnel (cloudflared) -> web (nginx) -> app (PHP-FPM) -> db (PostgreSQL)
                                                                                                             -> ssr (Node)
```

- **A VM of its own, not apps01.** apps01 runs the Hub; building images and a full disk there would hit the Hub. The VM gets
  2 GB of memory, 30 GB of disk and a firewall that keeps it away from the home network (only works with the cluster firewall on).
- **PostgreSQL has its own container** in that VM, on a network without a way out.
- **Before the first run**, in the Cloudflare dashboard, Networking > Tunnels: a new tunnel (not the one of apps01) with the public
  hostname of the site -> `http://web:8080`. The script asks for its token, hidden; it goes to the VM over stdin and is only
  stored there. A token of a tunnel with other addresses is refused.
- **Updates.** `0008-nieuwe-site-bijwerken.sh` runs in the VM every 15 minutes: it builds each new commit of the followed branch
  (`BRANCH` in `/opt/aquatechservice-site/.env`, default `main`), checks the pages and goes back to the previous version when
  they fail. By hand, on the host: `aquatechservice-site controleren` (only looks) and `aquatechservice-site bijwerken` (at once).
  `aquatechservice-site` is the copy of 0007 that it puts in `/usr/local/sbin`; running a newer 0007 replaces it.
- **Later in the admin.** 0008 writes the running and the available version to `/opt/aquatechservice-site/update/status/status.json`.
  Mount that folder read-only in `app`. For the buttons, let the admin write a request file that a systemd path unit in the VM
  picks up, as `0006-updaten-vanuit-de-app.sh` of the Hub does; the app never gets the Docker socket.
- **Search engines.** nginx sends `X-Robots-Tag: noindex, nofollow` for every address except `aquatechservice.nl`.
- **Not there yet:** database migrations and back-ups, because there are no tables. Add both to 0008 with the first migration.
- There is no login on the VM: `qm guest exec <id> -- <command>` on the host.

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
