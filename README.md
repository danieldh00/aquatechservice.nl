# aquatechservice.nl

| Folder | What |
| --- | --- |
| `backend/` | The new site: Laravel 13, PHP 8.5 |
| `frontend/` | The pages and components of the new site: Vue 3, rendered on the server with Inertia SSR |
| `ops/` | The new site in Docker: PHP-FPM, SSR, nginx and PostgreSQL, each in its own container |
| `vps/` | Server scripts: the new site on Proxmox and the old sites on a VPS, see `vps/README.md` |
| everything else | The captured copy of the old site, see `MISSING.md` |

## Status of the new site
All public pages are there and equal to the old ones. Their content comes straight from the captured copy: `CapturedPages`
reads it, behind the interface `PageContent`. Nothing is imported yet.

This waits until the CMS of the old site has been seen: the tables, the import, the admin with its login, and sending the
contact and quote forms (they are shown, but there is no route that receives them). A version that reads the database then
takes the place of `CapturedPages` in `AppServiceProvider`; the Vue side keeps its data (`frontend/src/site/model.ts`).

## Development
Needs PHP 8.5 (with `pdo_pgsql`), Composer and Node 24.

```bash
cd backend && composer install && cp .env.example .env && php artisan key:generate
cd ../frontend && npm ci && npm run build

# in two terminals, both in backend/
node bootstrap/ssr/ssr.mjs
PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload
```

The site is then on http://127.0.0.1:8000. For work on the Vue side, `npm run dev` in `frontend/` refreshes the browser by itself.

## Checks
- `backend/`: `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `php artisan test`
- `frontend/`: `npm run lint`, `npm run type-check`, `npm test`
- `npm run compare` in `frontend/`, with the site running: every page against the old one, in HTML and in screenshots
  (once `npx playwright install chromium`). The options are at the top of `scripts/compare.mjs`.
- `ops/smoke-test.sh`: builds the containers, starts them and asks for a few pages

## Containers
`ops/compose.yaml` publishes no ports: a tunnel in the network `edge` reaches `web` on port 8080. It needs `APP_URL` and
`SECRETS_DIR`, a folder with the files `app_key` and `db_password`, readable for the containers. `ops/compose.tunnel.yaml`
adds that tunnel. `vps/scripts/0007-proxmox-site-vm.sh` sets it all up on the Proxmox host, see `vps/README.md`.
