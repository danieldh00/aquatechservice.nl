#!/usr/bin/env bash
# Review cache for the Claude reviews: a review covers the pull request's own change, not its base.
# A rebase or a merge of the base branch that leaves the own diff unchanged needs no new review.
#
#   review-cache.sh hash <base-ref> <head-ref>     prints the key of the own diff (patch-id, without line numbers, with spaces)
#   review-cache.sh lookup <kind> <key> <pr>       exit 0 when exactly this key was approved before
#   review-cache.sh store <kind> <key> <pr>        records an approval (call only after an approving verdict)
#
# <kind> is code or security. The approval is a comment by github-actions[bot] on the pull request, with a marker.
# Raise CACHE_VERSION when the review prompts change: older approvals no longer count then.
# Needs (lookup/store): GH_TOKEN, GITHUB_REPOSITORY, gh. Copied from danieldh00/Aquatech.
set -uo pipefail
CACHE_VERSION=2

case "${1:-}" in
  hash)
    patch=$(git diff --no-color --binary "$2...$3" | git patch-id --verbatim | cut -d' ' -f1) || exit 1
    [ -n "$patch" ] || { echo "lege diff" >&2; exit 1; }
    printf '%s:%s' "$CACHE_VERSION" "$patch" | sha256sum | cut -d' ' -f1
    ;;
  lookup)
    marker="<!-- claude-review-cache:$2 -->"
    gh api "repos/$GITHUB_REPOSITORY/issues/$4/comments" --paginate --jq \
      '.[] | select(.user.login == "github-actions[bot]") | .body' 2>/dev/null \
      | grep -F "$marker hash=$3" >/dev/null
    ;;
  store)
    marker="<!-- claude-review-cache:$2 -->"
    body="$marker hash=$3
Claude $2 review: akkoord voor diff \`${3:0:12}\`. Een push die de eigen diff niet wijzigt (rebase, samenvoeging van de basisbranch) hergebruikt dit oordeel."
    id=$(gh api "repos/$GITHUB_REPOSITORY/issues/$4/comments" --paginate --jq \
      ".[] | select(.user.login == \"github-actions[bot]\" and (.body | startswith(\"$marker\"))) | .id" | head -n 1)
    if [ -n "$id" ]; then
      gh api -X PATCH "repos/$GITHUB_REPOSITORY/issues/comments/$id" -f body="$body" >/dev/null
    else
      gh api -X POST "repos/$GITHUB_REPOSITORY/issues/$4/comments" -f body="$body" >/dev/null
    fi
    ;;
  *) echo "gebruik: hash|lookup|store" >&2; exit 2 ;;
esac
