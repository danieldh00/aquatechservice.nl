#!/usr/bin/env bash
# Tests .github/scripts/release-checked.sh with a local git repository. It is here because guards.yml runs vps/tests/.
set -euo pipefail
CHECK="$(cd "$(dirname "$0")/../../.github/scripts" && pwd)/release-checked.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export GITHUB_EVENT_PATH="$WORK/event" GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.com
git init -q -b main "$WORK/repo"; cd "$WORK/repo"
commit() { mkdir -p "$(dirname "$1")"; echo "$RANDOM" >>"$1"; git add .; git commit -qm "$1"; git rev-parse HEAD; }
check() { # <pass|stop> <base branch> <head branch> <head commit> <body>
  local result=pass
  jq -n --arg base "$2" --arg ref "$3" --arg sha "$4" --arg main "$main" --arg body "$5" \
    '{pull_request: {base: {ref: $base, sha: $main}, head: {ref: $ref, sha: $sha}, body: $body}}' >"$WORK/event"
  bash "$CHECK" >"$WORK/out" 2>&1 || result=stop
  [ "$result" = "$1" ] || { echo "FAIL: $result instead of $1 for $3 to $2" >&2; cat "$WORK/out" >&2; exit 1; }
}

main="$(commit start)"
git checkout -qb develop; first="$(commit backend/a)"; second="$(commit backend/b)"
git update-ref refs/remotes/origin/develop "$second"
release="$(git commit-tree "$first^{tree}" -p "$first" -p "$main" -m release)"
check pass develop feature "$second" ''
check stop main feature "$second" "<!-- release-tested: $second -->"
echo "ok only a release goes to main"
check stop main release/x "$release" 'No mark'
check stop main release/x "$release" "<!-- release-tested: $main -->"
check stop main release/x "$release" "<!-- release-tested: 0123456789012345678901234567890123456789 -->"
check pass main release/x "$release" "<!-- release-tested: $first -->"
check pass main release/x "$release" "<!-- release-tested: $second -->"
echo "ok a release needs a check of everything in it"
git checkout -q --detach "$first"; extra="$(commit backend/extra)"
check stop main release/x "$extra" "<!-- release-tested: $first -->"
check stop main release/x "$extra" "<!-- release-tested: $extra -->"
check stop main release/x "$(git commit-tree "$extra^{tree}" -p "$first" -p "$main" -m release)" "<!-- release-tested: $first -->"
check stop main release/x "$(git commit-tree "$first^{tree}" -p "$first" -p "$extra" -m release)" "<!-- release-tested: $first -->"
check stop main release/x "$(git commit-tree "$extra^{tree}" -p "$extra" -p "$main" -m release)" "<!-- release-tested: $extra -->"
echo "ok nothing else comes along with a release"
git checkout -q main; check pass main workflow "$(commit .github/workflows/x.yml)" ''
echo "ok the workflows go straight to main"
