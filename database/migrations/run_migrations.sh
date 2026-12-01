#!/bin/bash
# Thin wrapper. Migration order, history and fail-fast live in scripts/apply_migrations.php.
set -eu
PHP_BIN="${PHP_BIN:-php}"
exec "$PHP_BIN" "$(dirname "$0")/../../scripts/apply_migrations.php" "$@"
