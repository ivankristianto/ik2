#!/usr/bin/env bash
# SessionStart hook: remember HEAD so on-stop.sh can tell what this session committed.
# Keeps the first value on resume or compact. Always exits 0: a missing base only
# means on-stop.sh falls back to the working tree.

input=$(cat)
session=$(printf '%s' "$input" | sed -n 's/.*"session_id"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | tr -cd 'A-Za-z0-9-')
state_dir=/tmp/ik2-checks
base_file="$state_dir/${session:-unknown}.base"

mkdir -p "$state_dir" 2>/dev/null
if [ ! -s "$base_file" ]; then
	git -C "${CLAUDE_PROJECT_DIR:-.}" rev-parse HEAD >"$base_file" 2>/dev/null || rm -f "$base_file"
fi
echo "on-session-start: base recorded"
exit 0
