#!/usr/bin/env bash
# Tests .github/scripts/already-tested.sh with a fake `gh`. It is here because guards.yml runs vps/tests/.
set -euo pipefail
SCRIPT="$(cd "$(dirname "$0")/../../.github/scripts" && pwd)/already-tested.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir "$WORK/bin"
cat >"$WORK/bin/gh" <<'SH'
#!/usr/bin/env bash
path="${2#repos/x/site/}"
[ "$path" != "${BROKEN:-}" ] || { echo '{"message":"Server Error"}'; exit 1; }
case "$path" in
  commits/PUSH) echo '{"commit":{"tree":{"sha":"TREE"}},"parents":[{"sha":"BASE"},{"sha":"HEAD"}]}' ;;
  commits/PUSH/pulls) echo "$PULLS" ;;
  commits/HEAD) echo '{"commit":{"tree":{"sha":"'"$TREE"'"}}}' ;;
  compare/BASE...HEAD) echo '{"status":"'"$COMPARE"'"}' ;;
  'commits/HEAD/check-runs?check_name=ci&filter=latest') echo "$CHECKS" ;;
esac | jq -r "$4"
SH
chmod +x "$WORK/bin/gh"
export PATH="$WORK/bin:$PATH" GITHUB_REPOSITORY=x/site GITHUB_SHA=PUSH GITHUB_EVENT_PATH="$WORK/event"

run() { # <expected exit code> <description> [VARIABLE=value ...]
  local want="$1" name="$2" code=0; shift 2
  echo '{"before":"BASE"}' >"$WORK/event"
  env TREE=TREE COMPARE=ahead PULLS='[{"merged_at":"2026-01-01","merge_commit_sha":"PUSH","head":{"sha":"HEAD"}}]' \
    CHECKS='{"check_runs":[{"app":{"slug":"github-actions"},"conclusion":"success"}]}' "$@" bash "$SCRIPT" ci >"$WORK/out" 2>&1 || code=$?
  [ "$code" = "$want" ] || { echo "FAIL: $name: exit code $code instead of $want" >&2; cat "$WORK/out" >&2; exit 1; }
  echo "ok $name"
}
checks() { echo "CHECKS={\"check_runs\":[$1]}"; }

run 0 'the same content with a green check is not tested again'
run 1 'a merge that differs from the head' TREE=OTHER
run 1 'a head behind its base' COMPARE=diverged
run 1 'a push without a pull request' PULLS='[]'
run 1 'a pull request that only contains the commit' PULLS='[{"merged_at":"2026-01-01","merge_commit_sha":"OTHER","head":{"sha":"HEAD"}}]'
run 1 'a failed check' "$(checks '{"app":{"slug":"github-actions"},"conclusion":"failure"}')"
run 1 'a check that still runs next to a green one' "$(checks '{"app":{"slug":"github-actions"},"conclusion":"success"},{"app":{"slug":"github-actions"},"conclusion":null}')"
run 1 'no check, or one of another app' "$(checks '{"app":{"slug":"other"},"conclusion":"success"}')"
for path in commits/PUSH commits/PUSH/pulls commits/HEAD compare/BASE...HEAD 'commits/HEAD/check-runs?check_name=ci&filter=latest'; do run 1 "an API error on $path" BROKEN="$path"; done
echo '{"before":"EARLIER"}' >"$WORK/event2"; run 1 'several commits in one push' GITHUB_EVENT_PATH="$WORK/event2"
