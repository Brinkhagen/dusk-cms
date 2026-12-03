#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

case "${1:-}" in
  mariadb) port="${DUSK_MARIADB_PORT:-3307}" ;;
  mysql) port="${DUSK_MYSQL_PORT:-3308}" ;;
  *) echo 'Usage: bash scripts/check-database.sh mariadb|mysql' >&2; exit 2 ;;
esac

# These tests own the two dusk_test_ fixture tables in the disposable dusk_test database.
unset DUSK_DB_TLS_CA
export DUSK_DB_TEST_ENGINE="$1"
export DUSK_DB_HOST=127.0.0.1 DUSK_DB_PORT="$port"
export DUSK_DB_NAME=dusk_test DUSK_DB_USER=dusk_test DUSK_DB_PREFIX=dusk_test_
export DUSK_DB_PASSWORD="${DUSK_TEST_DB_PASSWORD:-dusk-local-test-only}"
exec php vendor/bin/phpunit tests/Database
