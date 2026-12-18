#!/usr/bin/env bash
#
# Run PHPUnit for several lists of test classes side by side, each with its own
# database tables. Runs inside the test site's container; see test-php.sh.
#
# Usage: tools/test-php-parts.sh <Class|Class> [<Class|Class>...]

set -uo pipefail

logs="$(mktemp -d)"
trap 'rm -rf "$logs"' EXIT

pids=()
part=0
for classes in "$@"; do
	part=$((part + 1))
	GALERIO_TESTS_PART=$part vendor/bin/phpunit --do-not-cache-result --filter "^($classes)::" >"$logs/$part" 2>&1 &
	pids[part]=$!
done

failed=0
for ((i = 1; i <= part; i++)); do
	if wait "${pids[i]}"; then
		echo "Part $i: $(grep -E '^(OK|Tests:|Time:)' "$logs/$i" | tr '\n' ' ')"
	else
		failed=1
		echo "Part $i failed:"
		cat "$logs/$i"
	fi
done

exit "$failed"
