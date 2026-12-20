#!/usr/bin/env bash
# Every fast check this repo has, in one command: installs, tests, lint, types, build.
# Prints a failure list at the end and exits 1 if anything failed. Needs Docker, git,
# curl and Node 24 on the host. Slower checks (smoke tests, image builds) stay in CI.

set -uo pipefail

cd "$(dirname "$0")/.." || exit 1

LOG_DIR=$(mktemp -d "${TMPDIR:-/tmp}/ik2-check.XXXXXX")
FAILED=()
TOOLS=(docker compose --profile tools run --rm -T)

step() {
	local name=$1
	shift
	local log="$LOG_DIR/${name//[^a-zA-Z0-9]/-}.log"
	local start=$SECONDS
	if "$@" >"$log" 2>&1; then
		printf 'ok    %-22s %3ss\n' "$name" $((SECONDS - start))
		return 0
	fi
	printf 'FAIL  %-22s %3ss\n' "$name" $((SECONDS - start))
	tail -n 60 "$log" | sed 's/^/      /'
	FAILED+=("$name")
	return 1
}

skip() {
	printf 'skip  %-22s (%s)\n' "$1" "$2"
	FAILED+=("$1 (skipped: $2)")
}

docker_up() {
	docker info >/dev/null 2>&1 && return 0
	# The stack runs on OrbStack here; Docker Desktop is the fallback.
	if [ "$(uname -s)" = Darwin ]; then
		open -a OrbStack 2>/dev/null || open -a Docker 2>/dev/null
	fi
	for _ in $(seq 1 45); do
		docker info >/dev/null 2>&1 && return 0
		sleep 2
	done
	echo "Docker daemon is not running and could not be started"
	return 1
}

embedder_install() {
	local dir=services/embedder
	if [ -f "$dir/node_modules/.package-lock.json" ] &&
		[ "$dir/node_modules/.package-lock.json" -nt "$dir/package-lock.json" ]; then
		echo "node_modules is current"
		return 0
	fi
	npm ci --prefix "$dir" --no-audit --no-fund
}

if step docker docker_up; then
	if step composer-install "${TOOLS[@]}" composer install --no-interaction --no-progress; then
		step phpunit "${TOOLS[@]}" composer test
		step phpcs "${TOOLS[@]}" composer lint
		step phpstan "${TOOLS[@]}" composer analyse
	else
		skip php-checks "composer install failed"
	fi
	if step pnpm-install "${TOOLS[@]}" pnpm install --frozen-lockfile; then
		step eslint "${TOOLS[@]}" pnpm lint:js
		step stylelint "${TOOLS[@]}" pnpm lint:css
		step tokens-check "${TOOLS[@]}" pnpm tokens:check
		step build "${TOOLS[@]}" pnpm build
	else
		skip js-checks "pnpm install failed"
	fi
else
	skip php-js-checks "no Docker"
fi

# The secret-scan tests drive git and a macOS or Linux binary, so they run on the host.
if step betterleaks-install scripts/secret-scan.sh install; then
	step node-tests node --test 'tests/*.test.mjs'
else
	skip node-tests "betterleaks install failed"
fi

if step embedder-install embedder_install; then
	step embedder-tests npm test --prefix services/embedder
else
	skip embedder-tests "npm ci failed"
fi

rm -rf "$LOG_DIR"

echo
if [ ${#FAILED[@]} -eq 0 ]; then
	echo "check.sh: all checks passed"
	exit 0
fi
echo "check.sh: ${#FAILED[@]} failed:"
printf '  - %s\n' "${FAILED[@]}"
exit 1
