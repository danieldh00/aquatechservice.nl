# aquatechservice.nl

Static copy of the live company site (captured 2026-12-28), plus `vps/`: Docker setup and numbered scripts for the servers: the old sites on a VPS and the new site on Proxmox (`vps/README.md`).
The new site (Laravel, Vue with Inertia SSR, PostgreSQL) is in `backend/`, `frontend/` and `ops/`; `README.md` has the status and the commands.
`MISSING.md` lists how the copy was made and what is not in it. The site itself is in Dutch; keep its texts Dutch.

- Work in English internally (code comments, commits, notes); reply to Daniël in Dutch, tersely.
- The new site must look and work exactly like the old one: run `npm run compare` in `frontend/` after a change to a page or component.
- Build pages from the components in `frontend/src/components/`; extend one before adding another.
- PostgreSQL only.
- Server work goes in a script in `vps/scripts/` (numbered, safe to run twice, `--dry-run`), never as a loose command in chat.
- No secrets, customer names or personal data in the repo.

## External search: Firecrawl
- For external data (web search, reading pages, structured data, developer docs, papers, legislation) use the Firecrawl connector, not
  WebSearch, WebFetch or the `web-fetch` agent. If its tools are deferred, load them with ToolSearch (query `firecrawl`). Tell subagents
  that search externally the same.
- Use another web tool only when Firecrawl is missing, fails or does not fit (page behind a login, local page), and say so in one line.
- Never put customer names, personal data, internal hostnames or secrets in a query or in `objective`.

## Pull requests
- Branch from `origin/develop` and open the pull request to `develop` (to `main` while `develop` does not exist yet). Merge only
  through auto-merge with the Claude code review and the Claude security review green. Workflow files go in their own pull
  request, which Daniël merges. Details: `docs/pull-requests.md`.
