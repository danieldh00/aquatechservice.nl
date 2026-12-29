# Pull requests, reviews and merging

Same setup as `danieldh00/Aquatech`, with a smaller release step (no release notes or image builds; version numbers count themselves, see
`vps/README.md`). Daniël, 2026-12-29: no longer everything straight to `main`, because he wants to see changes before they are live.

| Branch | Runs on | What gets in |
| --- | --- | --- |
| `develop` | the test site, aquatechservice.den-hollander.com, within 15 minutes | every pull request |
| `main` | live, aquatechservice.nl, the next night or by hand | only releases of what Daniël approved |

## Flow
1. Branch from `origin/develop`, pull request to `develop`. Work in a draft; mark it ready for review when it is done.
   A draft gets no review, so both Claude checks are red until then. What touches signing in, forms, uploads, mail, the cache or the
   server also gets a test for abuse and overload: `docs/abuse-checks.md`.
2. Required checks: `Claude code review`, `Claude security review`, `guards` (server scripts, workflow syntax), `secrets`
   (gitleaks) and `ci` (tests and build of the app, `app-ci.yml`). A check that was cancelled because two runs started at
   once (for example a new base and ready for review at the same moment) keeps the pull request blocked: re-run it.
   After the merge `ci` does not test again what the pull request already tested on exactly the same content
   (`.github/scripts/already-tested.sh`); when the base moved in between, everything runs.
3. Fix blocking findings, answer the others briefly with a reason. A new push starts a review of that push only.
4. Turn on auto-merge (merge commit) when the pull request is ready for review. A blocking verdict keeps its check red, so it
   only merges once all required checks are green. GitHub refuses auto-merge when everything is already green. Smaller
   findings that come in with an approval go into a next pull request.
5. For a melding: put "Melding: TAK-xxxx" in the text and link the pull request in the dashboard. That, and testing after the
   merge, is in `CLAUDE.md` under "Meldingen".

## Release
1. After the merge into `develop`, wait until the test site runs it. Claude goes through "Before every release" in `docs/abuse-checks.md`
   itself, in a sandbox and on the test site, and then asks Daniël to look: a melding goes to `testing`, other work is asked in the chat
   with a link to the page.
2. He approves a melding with the button in the dashboard, other work in his own words in the chat. An approval by Claude
   (`approve-request`) does not count for a release.
3. Save the unchanged answer of `list-open-requests` for this project to a file, outside the repository, and run
   `node scripts/release-gate.mjs --requests <file> [--approved <numbers of pull requests he approved in the chat>]`. It only looks.
   It takes the oldest merges on `develop` up to the first one that is not approved. So something that waits holds back what
   came after it: approve it, or revert it on `develop`, and then he approves both numbers.
   It also refuses a release that was not checked: `--tested <commit>` is the commit of `develop` for which both
   parts of that list were done, in the sandbox and on the test site, `--audited <commit>` the one for which the short audit was done that
   a large release needs. At that moment the test site has to run everything in the release and pass `scripts/check-test-site.mjs`. `https://<test address>/release` tells its commit.
   Only pass a commit for which that work was really done: the release names it.
4. The same with `--open` makes the pull request to `main`, on a branch `release/...` that stays as it is, with auto-merge. All
   checks and both reviews run there again. A finding is fixed through `develop`; then close the release and run the script again.
5. After the merge live has it the next night (02:00 to 05:00), or at once with "Nu bijwerken" on https://aquatechservice.nl/updates.
   Run the script again: it prints which meldingen can be set to `done`, and with which version.

Work without anything visible (`docs/`, `scripts/`, `vps/`, `.github/`, `.claude/`, `*.md`) needs no approval. It goes along with the next
release and does not start one. An urgent fix goes the same way: `develop`, look, release, "Nu bijwerken".

## Rules
- Nothing is merged without both reviews green on the current head, also for docs and small changes.
- A change in `.github/workflows/` goes in its own pull request, which Daniël merges. The review action refuses to run on a
  pull request with another `claude-review.yml` than `main` has, so its review checks are always red there. That file goes straight to
  `main`, and right after it `main` goes to `develop` with a pull request; until then the reviews on `develop` are red too.
- A pull request from `main` to `develop` is only needed after such a direct change. After a release it is not.
- Admins can bypass the rulesets inside a pull request, only meant for the case above. Claude never uses that: it merges
  through auto-merge, never with a direct merge call.
- Raise `CACHE_VERSION` in `.github/scripts/review-cache.sh` when the review prompts change.

## One-time setup (owner)
Order matters: a required check that has never run blocks every pull request.
1. The Claude GitHub App has access to this repository: https://github.com/apps/claude
2. Settings > Secrets and variables > Actions > New repository secret: `CLAUDE_CODE_OAUTH_TOKEN`, made with
   `claude setup-token`. Optional variables: `CLAUDE_REVIEW_MODEL` and `CLAUDE_REVIEW_MODEL_PUSH`.
3. Merge the pull request that adds this setup.
4. Settings > General > Pull Requests: tick *Allow auto-merge*; keep merge commits on.
5. Settings > Rules > Rulesets > New ruleset > Import a ruleset: `.github/rulesets/main.json`.
   The same with `develop.json`. The files are only the source for the import: a later change has to be made in the settings as well.

## Reviewing what was already on `main`
Everything is reviewed, also the code from before this setup (Daniël 2026-12-28). Once the setup works, before any app code
is merged:
1. Create the branch `review-basis` from the first commit of the repository and a branch from the current `main`.
2. Open a pull request between them, title "Review van de basis (niet mergen)". Both reviews then cover the whole repository.
3. Fix the findings in normal pull requests, then close this one without merging and delete both branches.
