#!/usr/bin/env bash
#
# Start the test site in CI, with retries for intermittent WordPress.org
# download errors.
#
# Usage: tools/ci-start-wordpress.sh

set -euo pipefail

for wait in 15 45 0; do
	if npm run env:test:start; then
		exit 0
	fi

	if [ "$wait" -gt 0 ]; then
		echo "::warning::WordPress didn't start. Trying again in $wait seconds."
		sleep "$wait"
	fi
done

echo "::error::WordPress didn't start in three tries."
exit 1
