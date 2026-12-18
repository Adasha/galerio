#!/usr/bin/env bash
#
# Run the whole PHPUnit suite in parts, side by side. Each part has its own
# database tables. Tests that handle uploaded files are kept in one part, as
# they share the uploads folder.
#
# Usage: npm run test:php:parts

set -euo pipefail

cd "$(dirname "$0")/.."

parts=4
logs="$(mktemp -d)"
trap 'rm -rf "$logs"' EXIT

declare -a names sizes
for ((i = 1; i <= parts; i++)); do
	names[i]=""
	sizes[i]=0
done

# Largest files first, each to the part with the least so far.
while read -r size file; do
	class="$(grep -m1 -oP '^(final )?class \K\w+' "$file")"
	to=1

	if ! grep -qE 'upload|update_attached_file|file_put_contents' "$file"; then
		for ((i = 2; i <= parts; i++)); do
			if [ "${sizes[i]}" -lt "${sizes[to]}" ]; then to=$i; fi
		done
	fi

	names[to]+="${names[to]:+|}$class"
	sizes[to]=$((sizes[to] + size))
done < <(find tests/phpunit -name 'test-*.php' -printf '%s %p\n' | sort -k1,1nr -k2)

pids=()
for ((i = 1; i <= parts; i++)); do
	npx wp-env --config=.wp-env.test.json run cli --env-cwd=wp-content/galerio-repo \
		env "GALERIO_TESTS_PART=$i" vendor/bin/phpunit --do-not-cache-result --filter "^(${names[i]})::" \
		>"$logs/$i" 2>&1 &
	pids[i]=$!
done

failed=0
for ((i = 1; i <= parts; i++)); do
	if wait "${pids[i]}"; then
		echo "Part $i: $(grep -E '^(OK|Tests:|Time:)' "$logs/$i" | tr '\n' ' ')"
	else
		failed=1
		echo "Part $i failed:"
		sed -n '/^PHPUnit/,$p' "$logs/$i"
		[ -s "$logs/$i" ] && tail -5 "$logs/$i"
	fi
done

exit "$failed"
