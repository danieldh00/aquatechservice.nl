#!/usr/bin/env bash
# PreToolUse: points searches (Bash, Grep) and reads (Read, Glob) to the code graph. Argument: `search`, `read` or `compact`.
# Only a hint, it never blocks. Silent without a graph, without graphify and in CI.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" 2>/dev/null || exit 0
[ -f graphify-out/graph.json ] || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  bin="$(uv tool dir --bin 2>/dev/null)"
  # An empty entry in PATH would be the folder of the repository.
  export PATH="${bin:+$bin:}$HOME/.local/bin:$PATH"
  command -v graphify >/dev/null 2>&1 || exit 0
fi
graphify hook-guard "${1:-search}" 2>/dev/null
exit 0
