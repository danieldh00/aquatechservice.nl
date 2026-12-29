#!/usr/bin/env bash
# Tests scripts/release-gate.mjs with a local git repository and a fake `gh`. It is here because guards.yml runs vps/tests/.
set -euo pipefail
GATE="$(cd "$(dirname "$0")/../../scripts" && pwd)/release-gate.mjs"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export FAKE="$WORK" PATH="$WORK/bin:$PATH" RELEASE_REPOSITORY=x/site GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.com
mkdir -p "$WORK/bin" "$WORK/pulls"; echo '[]' >"$WORK/open"; echo '[]' >"$WORK/closed"
cat >"$WORK/bin/gh" <<'SH'
#!/usr/bin/env bash
path="${2#repos/x/site/}"
case "$4 $path" in
  'GET commits/'*) sha="${path#commits/}"; cat "$FAKE/pulls/${sha%/pulls}" 2>/dev/null || echo '[]' ;;
  'GET pulls?state=open'*) cat "$FAKE/open" ;;
  'GET pulls?state=closed'*) cat "$FAKE/closed" ;;
  'POST pulls') cat >"$FAKE/created"; echo '{"number":90,"html_url":"https://example.com/90"}' ;;
  *auto_merge) [ ! -e "$FAKE/refuse" ] || { echo 'Not Found' >&2; exit 1; }; echo "$4 $path $(cat)" >>"$FAKE/calls" ;;
  *) echo "$4 $path $(cat)" >>"$FAKE/calls" ;;
esac
SH
# The test site: the last argument is the address. It runs the commit in the file `runs`.
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
answer() { printf 'HTTP/2 %s\r\nx-robots-tag: noindex\r\n\r\n%s' "$1" "$2"; }
case "${@: -1}" in
  */release) answer 200 "$(cut -c1-12 "$FAKE/runs")-1700000000" ;;
  */dashboard) answer 302 '' ;;
  */updates/status | */contact/photo/1) answer 401 '' ;;
  */indienen) answer "$(cat "$FAKE/form")" '' ;;
  */login) if [[ " $* " == *' @- '* ]]; then cat >/dev/null; answer 413 ''; else answer 200 ''; fi ;;
  *) answer 200 '<div data-server-rendered="true">' ;;
esac
SH
chmod +x "$WORK/bin/gh" "$WORK/bin/curl"; echo 422 >"$WORK/form"
git init -q --bare "$WORK/origin"; git init -q -b main "$WORK/repo"; cd "$WORK/repo"; git remote add origin "$WORK/origin"
echo 1.0 >VERSION; git add .; git commit -qm start; git push -q origin main; git checkout -qb develop; git push -q origin develop

fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
gate() { local code=0; node "$GATE" "$@" >"$WORK/out" 2>&1 || code=$?; [ "$code" = "$want" ] || fail "exit code $code instead of $want"; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }
tested() { git rev-parse develop >"$WORK/runs"; TESTED=(--tested "$(git rev-parse develop)"); } # the newest commit runs, and was looked at
change() { # <number> <file> <title> <body>: a merged pull request of two hours ago
  mkdir -p "$(dirname "$2")"; echo "$1" >"$2"; git add .; GIT_COMMITTER_DATE="$(date -d '2 hours ago' -Iseconds)" git commit -qm "Change $1"; git push -q origin develop
  local sha; sha="$(git rev-parse HEAD)"
  jq -n --arg sha "$sha" --argjson number "$1" --arg title "$3" --arg body "$4" '[{merge_commit_sha: $sha, number: $number, title: $title, body: $body}]' >"$WORK/pulls/$sha"
}
request() { # <state> <via> <when>
  jq -n --arg state "$1" --arg via "$2" --arg at "$(date -d "$3" -Iseconds)" '{requests: [{code: "TAK-0001", status: "te testen", approval: {state: $state, approved_via: $via, approved_at: $at}}]}' >"$WORK/requests"
}

want=0; gate; says 'main heeft alles'
change 1 docs/a.md 'Docs' ''; gate; says 'NIETS UIT TE BRENGEN'
echo "ok nothing to release, and docs alone are no release"

change 2 backend/a 'New footer' 'Melding: TAK-0001'; first="$(git rev-parse HEAD)"
want=3; gate; says 'geef het antwoord van get-request mee'
request waiting '' now; gate --requests "$WORK/requests" --open; says 'nog niet goedgekeurd'
request approved mcp now; gate --requests "$WORK/requests" --open; says 'alleen door Claude'
request approved dashboard '110 minutes ago'; gate --requests "$WORK/requests" --open; says 'vóór de laatste wijziging'
[ ! -e "$WORK/created" ] || fail "opened a release without an approval"
echo "ok waits for the button of a person, after the last change"

change 3 frontend/b 'New header' 'See TAK-0001'
request approved dashboard now; tested
gate --requests "$WORK/requests" --open; says 'EERST NAKIJKEN: loop docs/abuse-checks.md na'
gate --requests "$WORK/requests" --open --tested "$(git rev-parse "$first^")"; says 'EERST NAKIJKEN: loop docs/abuse-checks.md na'
gate --requests "$WORK/requests" --open --tested 0123456789ab; says 'EERST NAKIJKEN: loop docs/abuse-checks.md na'
git rev-parse "$first^" >"$WORK/runs"; gate --requests "$WORK/requests" --open "${TESTED[@]}"; says 'zonder alles van deze release'; tested
echo 500 >"$WORK/form"; gate --requests "$WORK/requests" --open "${TESTED[@]}"; says 'testsite: empty form: status 500'; echo 422 >"$WORK/form"
[ ! -e "$WORK/created" ] || fail "opened a release that was not checked on the test site"
echo "ok waits until the test site runs it, works, and somebody looked"

want=0; gate --requests "$WORK/requests" "${TESTED[@]}"; says 'KLAAR: New footer (#2)'; says 'WACHT: New header (#3): geen melding'
[ ! -e "$WORK/created" ] || fail "changed something without --open"
touch "$WORK/refuse"; gate --requests "$WORK/requests" --open "${TESTED[@]}"; says 'RELEASE GEOPEND'; says 'LET OP: auto-merge staat niet aan'; rm "$WORK/refuse"
branch="$(jq -r .head "$WORK/created")"; release="$(git -C "$WORK/origin" rev-parse "$branch")"
[ "$(git rev-parse "$release^1")" = "$first" ] && [ "$(git rev-parse "$release^2")" = "$(git rev-parse main)" ] && [ ! "$release" = "$first" ] || fail "the release has something else in it"
[ "$(jq -r '.title + .base' "$WORK/created")" = 'Release: New footermain' ] || fail "pull request"
echo "ok releases the approved oldest part only"

jq -n --arg sha "$release" --arg ref "$branch" '[{number: 90, html_url: "https://example.com/90", head: {sha: $sha, ref: $ref, repo: {full_name: "x/site"}}}]' >"$WORK/open"
gate --requests "$WORK/requests" --open; says 'RELEASE STAAT OPEN'
grep -q 'PUT pulls/90/ccr/auto_merge {"merge_method":"merge"}' "$WORK/calls" || fail "auto-merge not tried again"
want=3; request waiting '' now; gate --requests "$WORK/requests" --open; says 'MOET DICHT'; grep -q 'PATCH pulls/90 {"state":"closed"}' "$WORK/calls" || fail "not closed"
echo "ok closes a release that lost its approval"

git checkout -q main; git merge -q --no-ff "$release" -m 'Merge pull request #90'; git push -q origin main; git checkout -q develop; echo '[]' >"$WORK/open"
jq -n --arg sha "$(git rev-parse main)" --arg at "$(date -d '1 minute' -Iseconds)" '[{merged_at: $at, merge_commit_sha: $sha, head: {ref: "release/x"}, body: "<!-- release-codes: TAK-0001 -->"}]' >"$WORK/closed"
request approved dashboard now; gate --requests "$WORK/requests"; says 'OP DONE ZETTEN: TAK-0001, versie 1.0.1'; says 'WACHT: New header'
want=0; rm "$WORK/created"; gate --approved 3 --open "${TESTED[@]}"; says 'KLAAR: New header (#3)'; [ "$(jq -r .title "$WORK/created")" = 'Release: New header' ] || fail "second release"
release="$(git -C "$WORK/origin" rev-parse "$(jq -r .head "$WORK/created")")"
jq --arg sha "$release" '[{number: 91, html_url: "https://example.com/91", body, head: {sha: $sha, ref: .head, repo: {full_name: "x/site"}}}]' "$WORK/created" >"$WORK/open"
gate --open; says 'RELEASE STAAT OPEN'; echo '[]' >"$WORK/open"
echo "ok gives the version of what was released, and takes an approval from the chat"

git checkout -q main; echo hotfix >frontend-b; mkdir -p frontend; echo other >frontend/b; git add .; git commit -qm hotfix; git push -q origin main; git checkout -q develop
want=3; gate --approved 3 --open; says 'CONFLICT'
git merge -q -s ours --no-edit main; git push -q origin develop; gate --approved 3; says 'WACHT: Merge branch'
echo "ok stops at a conflict, and at a merge with something of its own in it"

git checkout -q main; git reset -q --hard "$(git rev-parse develop)"; git push -q -f origin main; git checkout -q develop
change 4 ops/compose.yaml 'Server' ''; change 5 frontend/c 'Text' ''; tested
want=3; gate --approved 4,5 --open "${TESTED[@]}"; says 'grote release'
want=0; gate --approved 4,5 "${TESTED[@]}" --audited "$(git rev-parse develop)"; says 'KLAAR: Text (#5)'
echo "ok asks for an audit of the whole when the server changes"
