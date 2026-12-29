# Pull requests, reviews and merging

Same setup as `danieldh00/Aquatech`, without its release tooling (release notes, image builds; version numbers count themselves, see `vps/README.md`) and without a
`develop` branch: everything goes straight to `main` (Daniël 2026-12-28, `develop` is not needed yet). The workflows already
listen to `develop` for when it is.

## Flow
1. Branch from `origin/main`, pull request to `main`. Work in a draft; mark it ready for review when it is done.
   A draft gets no review, so both Claude checks are red until then.
2. Required checks: `Claude code review`, `Claude security review`, `guards` (server scripts, workflow syntax), `secrets`
   (gitleaks) and `ci` (tests and build of the app, `app-ci.yml`). A check that was cancelled because two runs started at
   once (for example a new base and ready for review at the same moment) keeps the pull request blocked: re-run it.
3. Fix blocking findings, answer the others briefly with a reason. A new push starts a review of that push only.
4. Turn on auto-merge (merge commit) when the pull request is ready for review. A blocking verdict keeps its check red, so it
   only merges once all required checks are green. GitHub refuses auto-merge when everything is already green. Smaller
   findings that come in with an approval go into a next pull request.
5. For a melding: put "Melding: TAK-xxxx" in the text and link the pull request in the dashboard. That, and testing after the
   merge, is in `CLAUDE.md` under "Meldingen".

## Rules
- Nothing is merged without both reviews green on the current head, also for docs and small changes.
- A change in `.github/workflows/` goes in its own pull request, which Daniël merges. The review action refuses to run on a
  pull request that changes `claude-review.yml`, so its review checks are always red there.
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
   The file is only the source for the import: a later change in it has to be made in the settings as well.

## Reviewing what was already on `main`
Everything is reviewed, also the code from before this setup (Daniël 2026-12-28). Once the setup works, before any app code
is merged:
1. Create the branch `review-basis` from the first commit of the repository and a branch from the current `main`.
2. Open a pull request between them, title "Review van de basis (niet mergen)". Both reviews then cover the whole repository.
3. Fix the findings in normal pull requests, then close this one without merging and delete both branches.
