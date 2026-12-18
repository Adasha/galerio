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

# One wp-env command starts every part inside the container: several at once
# overwrite each other's record of the site, which then has to be restarted.
npx wp-env --config=.wp-env.test.json run cli --env-cwd=wp-content/galerio-repo \
	bash tools/test-php-parts.sh "${names[@]}"
