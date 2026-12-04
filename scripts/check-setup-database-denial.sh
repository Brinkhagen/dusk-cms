#!/usr/bin/env bash
set -euo pipefail

case "${1:-}" in
  mariadb) port="${DUSK_MARIADB_PORT:-3307}" ;;
  mysql) port="${DUSK_MYSQL_PORT:-3308}" ;;
  *) echo 'Usage: bash scripts/check-setup-database-denial.sh mariadb|mysql project' >&2; exit 2 ;;
esac
engine="$1"
project="${2:?Pass the running disposable Compose test project.}"
cd "$(dirname "${BASH_SOURCE[0]}")/.."

compose_file="$PWD/compose.yaml"
fixture="$(mktemp -d)"
account="dusk_probe_$(php -r 'echo bin2hex(random_bytes(6));')"
password="$(php -r 'echo bin2hex(random_bytes(16));')"
provisioned=no
sql() {
  docker compose -f "$compose_file" -p "$project" exec -T "$engine" sh -ec '
    if [ "$1" = mariadb ]; then client=mariadb; password=$MARIADB_ROOT_PASSWORD
    else client=mysql; password=$MYSQL_ROOT_PASSWORD; fi
    MYSQL_PWD="$password" exec "$client" --batch --skip-column-names -uroot dusk_test
  ' sh "$engine"
}
cleanup() {
  local result=$?
  if [[ "$provisioned" == yes ]]; then
    printf "DROP USER IF EXISTS '%s'@'%%';\n" "$account" | sql || result=1
  fi
  rm -rf -- "$fixture"
  exit "$result"
}
trap cleanup EXIT

# This credential exists only in the selected fixture Compose database and never grants schema writes.
provisioned=yes
printf "CREATE USER '%s'@'%%' IDENTIFIED BY '%s';\nGRANT SELECT ON dusk_test.* TO '%s'@'%%';\n" \
  "$account" "$password" "$account" | sql
mkdir "$fixture/site"
cp -a bin composer.json migrations src vendor "$fixture/site/"
cd "$fixture/site"
mkdir -p -m 0700 var/setup
unset DUSK_DB_TLS_CA
export DUSK_DB_HOST=127.0.0.1 DUSK_DB_PORT="$port"
export DUSK_DB_NAME=dusk_test DUSK_DB_USER="$account" DUSK_DB_PASSWORD="$password"
export DUSK_DB_PREFIX="${account}_"

php bin/check-install-database
token="$(php bin/issue-setup-token)"
if printf '%s\n' "$token" | jq -Rn '{token:input,email:"owner@example.test",password:"disposable-test-password"}' \
  | php bin/complete-setup >"$fixture/result" 2>&1; then
  exit 1
fi
grep -Fx 'Setup failed. Check preflight and the operator recovery instructions.' "$fixture/result"
grep -Eq '^in_progress [a-f0-9]{64}$' var/setup/state
if php bin/issue-setup-token >"$fixture/issue-result" 2>&1 || php bin/recover-setup >"$fixture/recovery-result" 2>&1; then
  exit 1
fi
[[ "$(printf "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'dusk_test' AND LEFT(TABLE_NAME, %s) = '%s';\n" \
  "${#DUSK_DB_PREFIX}" "$DUSK_DB_PREFIX" | sql)" == 0 ]]
printf 'Read-only database account failed safely at setup, with no created tables and no re-arming.\n'
