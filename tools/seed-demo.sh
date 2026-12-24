#!/usr/bin/env bash
#
# Prepare a wp-env site for Galerio development: activate Galerio and create
# demo content. Safe to re-run.
#
# Usage:
#   tools/seed-demo.sh            seed the development environment (port 8888)
#   tools/seed-demo.sh --test     seed the test environment (port 8889)
#   tools/seed-demo.sh --reset    delete demo content, then seed again
#   tools/seed-demo.sh --more     also add more demo content, for blocks that
#                                 need many items (not for the test environment)

set -euo pipefail

cd "$(dirname "$0")/.."

CONFIG_ARGS=()
SEED_ARGS=()
for arg in "$@"; do
	case "$arg" in
		--test) CONFIG_ARGS=( --config=.wp-env.test.json ) ;;
		--reset) SEED_ARGS+=( reset ) ;;
		--more) SEED_ARGS+=( more ) ;;
		*) echo "Unknown option: $arg" >&2; exit 1 ;;
	esac
done

wp() {
	npx wp-env "${CONFIG_ARGS[@]}" run cli wp "$@"
}

echo "==> Activating plugins and theme"
wp plugin activate galerio-core
wp theme activate galerio

echo "==> Configuring site"
wp rewrite structure '/%postname%/' --hard
wp option update blogname 'Galerio Demo'
wp option update blogdescription 'A gallery built with Galerio'

echo "==> Creating demo content"
wp eval-file wp-content/galerio-tools/seed/demo-content.php "${SEED_ARGS[@]}"

wp rewrite flush --hard
echo "==> Done"
