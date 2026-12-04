#!/usr/bin/env bash
set -euo pipefail

case "${1:-}" in
  mariadb) database_port="${DUSK_MARIADB_PORT:-3307}" ;;
  mysql) database_port="${DUSK_MYSQL_PORT:-3308}" ;;
  *) echo 'Usage: bash scripts/check-setup-wizard.sh mariadb|mysql' >&2; exit 2 ;;
esac
export DUSK_DB_HOST=127.0.0.1 DUSK_DB_PORT="$database_port"
export DUSK_DB_NAME=dusk_test DUSK_DB_USER=dusk_test DUSK_DB_PASSWORD=dusk-local-test-only
export DUSK_DB_PREFIX="dusk_wizard_$(php -r 'echo bin2hex(random_bytes(6));')_"
unset DUSK_DB_TLS_CA
cd "$(dirname "${BASH_SOURCE[0]}")/.."
temporary="$(mktemp -d)"
site="$temporary/site"
address="127.0.0.1:${PORT:-3015}"
origin="https://$address"
server=''
writable_directories=''

cleanup() {
  local result=$?
  if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
  if [[ "$result" != 0 && -f "$temporary/server.log" ]]; then cat "$temporary/server.log" >&2; fi
  if [[ -f "$site/var/setup/state" ]]; then
    cd "$site"
    php -r '
      require "vendor/autoload.php";
      $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
      $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
      foreach (["installation_owner", "users", "schema_migrations"] as $table) {
          $db->executeStatement("DROP TABLE IF EXISTS " . $config->table($table));
      }
    ' || result=1
  fi
  if [[ -n "$writable_directories" ]]; then chmod -R u+w "$site"; fi
  rm -rf -- "$temporary"
  exit "$result"
}
trap cleanup EXIT

mkdir "$site"
cp -a bin composer.json config migrations public src vendor "$site"
cd "$site"
mkdir -p -m 0700 var/setup/sessions
cat >fixture.php <<'PHP'
<?php
declare(strict_types=1);

use Dusk\Installer\Presentation\SetupWizard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require __DIR__ . '/vendor/autoload.php';

// This loopback test router does not ship with the application.
$_SERVER['HTTPS'] = 'on';
$request = Request::createFromGlobals();
$stack = new RequestStack();
$stack->push($request);
$templates = new Environment(
    new FilesystemLoader(__DIR__ . '/src/Installer/Presentation/templates'),
    ['strict_variables' => true, 'autoescape' => 'html'],
);
$origin = getenv('DUSK_FIXTURE_ORIGIN', true);
if ($request->getPathInfo() !== '/setup' || !is_string($origin)) {
    http_response_code(404);
    return;
}

new SetupWizard(__DIR__, $origin, $stack, $templates)($request)->send();
PHP
chmod -R a-w bin config migrations public src vendor
chmod a-w .
writable_directories=yes
DUSK_FIXTURE_ORIGIN="$origin" php -S "$address" -t public fixture.php >"$temporary/server.log" 2>&1 &
server=$!
url="http://$address/setup"
touch "$temporary/cookies"
request() {
  curl --noproxy 127.0.0.1 --silent --show-error --max-time 10 --cookie "$temporary/cookies" \
    --cookie-jar "$temporary/cookies" --dump-header "$temporary/headers" --output "$temporary/body" \
    --write-out '%{http_code}' "$@" "$url"
}
csrf() {
  sed -n 's/^.*name="csrf" value="\([^"]*\)".*$/\1/p' "$temporary/body"
}

[[ "$(request --retry 5 --retry-connrefused --retry-delay 1)" == 404 ]]
! grep -qi '^Set-Cookie:' "$temporary/headers"
token="$(php bin/issue-setup-token)"
[[ "$(request)" == 200 ]]
grep -q 'Enter the one-time setup token' "$temporary/body"
grep -qi '^Set-Cookie: __Host-DuskSetup=.*secure; HttpOnly; SameSite=Strict' "$temporary/headers"
activation="$(csrf)"
[[ "$(request -H 'Origin: https://untrusted.example' --data-urlencode "csrf=$activation" \
  --data-urlencode "token=$token")" == 403 ]]
[[ "$(request -H "Origin: $origin" --data-urlencode "csrf=$activation" --data-urlencode 'token=wrong')" == 403 ]]
[[ "$(request)" == 200 ]]
activation="$(csrf)"
old_id="$(awk '$6 == "__Host-DuskSetup" { print $7 }' "$temporary/cookies")"
[[ "$(request -H "Origin: $origin" --data-urlencode "csrf=$activation" --data-urlencode "token=$token")" == 303 ]]
new_id="$(awk '$6 == "__Host-DuskSetup" { print $7 }' "$temporary/cookies")"
[[ -n "$old_id" && -n "$new_id" && "$old_id" != "$new_id" ]]
[[ "$(request)" == 200 ]]
grep -q 'First administrator' "$temporary/body"
install="$(csrf)"
[[ "$(request -H "Origin: $origin" --data-urlencode "csrf=$install" --data-urlencode 'host=127.0.0.1' \
  --data-urlencode "port=$DUSK_DB_PORT" --data-urlencode "database=$DUSK_DB_NAME" \
  --data-urlencode "username=$DUSK_DB_USER" --data-urlencode "database_password=$DUSK_DB_PASSWORD" \
  --data-urlencode "prefix=$DUSK_DB_PREFIX" --data-urlencode 'email=owner@example.test' \
  --data-urlencode 'password=discardable-fixture-owner-password')" == 303 ]]
grep -qi '^Location: /admin/login' "$temporary/headers"
[[ "$(request)" == 404 ]]
[[ "$(request -H "Origin: $origin" --data-urlencode "csrf=$install")" == 404 ]]
env -u DUSK_DB_HOST -u DUSK_DB_PORT -u DUSK_DB_NAME -u DUSK_DB_USER -u DUSK_DB_PASSWORD -u DUSK_DB_PREFIX \
  php bin/check-installed
printf 'Internal wizard authorized setup, rotated the session, installed the owner, and denied replay.\n'
