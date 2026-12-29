#!/usr/bin/env bash
# release-checked.sh: exit code 1 for a pull request to main that is not a release of scripts/release-gate.mjs, because that script
# only opens one after the test site was checked. Anything else passes, also a change of only .github/, that Daniël merges himself
# (docs/pull-requests.md).
# Needs GITHUB_EVENT_PATH and a checkout with history. Test: vps/tests/release-checked.test.sh.
set -euo pipefail
event() { jq -r "$1 // empty" "$GITHUB_EVENT_PATH"; }
no() { echo "::error::$*"; exit 1; }

[ "$(event .pull_request.base.ref)" = main ] || { echo 'Not a pull request to main.'; exit 0; }
head="$(event .pull_request.head.sha)"; base="$(event .pull_request.base.sha)"
files="$(git diff --name-only "$base...$head")"
if ! grep -qv '^\.github/' <<<"$files"; then echo 'Only .github/.'; exit 0; fi
case "$(event .pull_request.head.ref)" in
  release/*) ;;
  *) no 'Naar main gaat alleen een release: node scripts/release-gate.mjs (docs/pull-requests.md).' ;;
esac
body="$(event .pull_request.body)"
tested="$(sed -nE 's/^<!-- release-tested: ([0-9a-f]{40}) -->\r?$/\1/p' <<<"$body" | sed -n 1p)"
[ -n "$tested" ] || no 'In deze release staat niet welke versie op de testsite is nagekeken. Maak hem met scripts/release-gate.mjs.'
# A release is one merge: the first parent is the commit of develop that is released, the second is main. Its content has to be
# exactly what git makes of those two, so nothing else can come along.
on() { git merge-base --is-ancestor "$1" "$2" 2>/dev/null; }
on "$tested" origin/develop || no "De nagekeken versie (${tested:0:12}) staat niet op develop."
on "$head^1" "$tested" || no "Deze release heeft meer dan wat op de testsite is nagekeken (${tested:0:12})."
on "$head^2" "$base" && [ "$(git merge-tree --write-tree "$head^1" "$head^2")" = "$(git rev-parse "$head^{tree}")" ] ||
  no 'Deze release is niet precies develop met main erin. Maak hem opnieuw met scripts/release-gate.mjs.'
echo "Checked on the test site: ${tested:0:12}."
