#!/usr/bin/env bash
# SessionStart: builds the code graph, so that sessions can use `graphify def|callers|query`.
# Code only (tree-sitter, no model, no key). Fixed version; an error never blocks the session.
GRAPHIFY_VERSION="0.9.129"
# Never in CI: the review jobs have secrets, so nothing from outside is installed there.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  command -v uv >/dev/null 2>&1 || pip install -q "uv==0.11.32" >/dev/null 2>&1 || exit 0
  uv tool install -q "graphifyy==${GRAPHIFY_VERSION}" >/dev/null 2>&1 || exit 0
  bin="$(uv tool dir --bin 2>/dev/null)"
  # An empty entry in PATH would be the folder of the repository.
  export PATH="${bin:+$bin:}$PATH"
fi
graphify update . >/dev/null 2>&1 && echo "Graphify: graph ready in graphify-out/." || true
exit 0
