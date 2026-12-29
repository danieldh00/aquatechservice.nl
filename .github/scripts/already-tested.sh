#!/usr/bin/env bash
# already-tested.sh <check>: exit code 0 when a pull request already tested exactly the content of this push, so that testing it
# again adds nothing. On any doubt (an API error, no pull request, another tree) the exit code is 1 and everything runs.
# All of this has to hold:
# 1. The push is one merge: the commit before it is the first parent of the pushed commit.
# 2. That merge comes from a pull request, and the pushed tree is the same as the tree of its head.
# 3. That head contains the commit before the push. The run of the pull request then tested this very tree.
# 4. The newest run of <check> on that head succeeded.
# Needs GH_TOKEN, GITHUB_REPOSITORY, GITHUB_SHA and GITHUB_EVENT_PATH. Test: vps/tests/already-tested.test.sh.
set -uo pipefail
check="$1"; api="repos/$GITHUB_REPOSITORY"
no() { echo "Test everything: $*"; exit 1; }

before="$(jq -r '.before // empty' "$GITHUB_EVENT_PATH")" || no "the event cannot be read"
commit="$(gh api "$api/commits/$GITHUB_SHA" --jq '"\(.commit.tree.sha) \(.parents[0].sha)"')" || no "the commit cannot be read"
read -r tree parent <<<"$commit"
[ -n "$before" ] && [ "$before" = "$parent" ] || no "this push is more than one merge"
head="$(gh api "$api/commits/$GITHUB_SHA/pulls" --jq "[.[] | select(.merged_at != null and .merge_commit_sha == \"$GITHUB_SHA\")][0].head.sha // empty")" || no "the pull request cannot be read"
[ -n "$head" ] || no "no pull request belongs to this commit"
[ "$(gh api "$api/commits/$head" --jq .commit.tree.sha)" = "$tree" ] || no "the merge differs from what the pull request tested"
[ "$(gh api "$api/compare/$parent...$head" --jq .status)" = ahead ] || no "the pull request was behind its base"
result="$(gh api "$api/commits/$head/check-runs?check_name=$check&filter=latest" --jq '[.check_runs[] | select(.app.slug == "github-actions") | .conclusion // "running"] | unique | join(" ")')" || no "the checks cannot be read"
[ "$result" = success ] || no "$check on $head: ${result:-no result}"
echo "Already tested: $check succeeded on $head, which has the same content."
