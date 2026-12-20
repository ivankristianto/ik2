#!/usr/bin/env bash
# Stop hook: run scripts/check.sh when this session changed something.
# Exit 0 lets Claude stop; exit 2 sends the failures (on stderr) back to Claude.
# Exit 1 would mean "hook broken" to Claude Code, so every path ends in 0 or 2.

MAX_TRIES=3
input=$(cat)
session=$(printf '%s' "$input" | sed -n 's/.*"session_id"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | tr -cd 'A-Za-z0-9-')
session=${session:-unknown}
state_dir=/tmp/ik2-checks
tries_file="$state_dir/$session.tries"
passed_file="$state_dir/$session.passed"
log="$state_dir/$session.log"
mkdir -p "$state_dir" 2>/dev/null

tries=$(cat "$tries_file" 2>/dev/null)
case "$tries" in '' | *[!0-9]*) tries=0 ;; esac

# Every exit 2 goes through here, so no failure sends Claude back more than MAX_TRIES times.
fail() {
	echo $((tries + 1)) >"$tries_file"
	echo "$(date '+%F %T') failed try $((tries + 1))" >>"$log"
	{
		printf '%s\n' "$1"
		echo
		echo "on-stop: failed (try $((tries + 1)) of $MAX_TRIES). Fix the failures above; if a check is wrong or cannot pass here, stop and report the blocker instead of working around it. Log: $log"
	} >&2
	echo "on-stop: checks failed"
	exit 2
}

if [ "$tries" -ge "$MAX_TRIES" ]; then
	rm -f "$tries_file"
	msg="on-stop: checks failed $MAX_TRIES times in a row, giving up so the session can end. Run scripts/check.sh before merging. Log: $log"
	echo "$(date '+%F %T') gave up after $MAX_TRIES failures" >>"$log"
	echo "$msg" >&2
	echo "$msg"
	exit 0
fi

project=${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}
cd "$project" 2>/dev/null || fail "on-stop: cannot cd to the project at $project"

# Without a base from on-session-start.sh, only uncommitted changes count.
base=$(cat "$state_dir/$session.base" 2>/dev/null)
head=$(git rev-parse HEAD 2>/dev/null)
base=${base:-$head}
dirty=$(git status --porcelain 2>/dev/null)

if [ -z "$dirty" ] && [ "$base" = "$head" ]; then
	rm -f "$tries_file"
	echo "on-stop: nothing changed, skipping checks"
	exit 0
fi

# Same tree as the last passing run: no need to spend two minutes again.
fingerprint=$( {
	echo "$head"
	echo "$dirty"
	git diff HEAD 2>/dev/null
	git ls-files -z -o --exclude-standard 2>/dev/null | xargs -0 git hash-object -- 2>/dev/null
} | git hash-object --stdin 2>/dev/null)
if [ -n "$fingerprint" ] && [ "$(cat "$passed_file" 2>/dev/null)" = "$fingerprint" ]; then
	rm -f "$tries_file"
	echo "on-stop: checks already passed for this tree"
	exit 0
fi

echo "$(date '+%F %T') run $((tries + 1)) base=$base head=$head" >>"$log"
output=$(bash scripts/check.sh 2>&1)
status=$?
printf '%s\n' "$output" >>"$log"

if [ "$status" -eq 0 ]; then
	rm -f "$tries_file"
	echo "$fingerprint" >"$passed_file"
	echo "on-stop: all checks passed"
	exit 0
fi

fail "$output"
