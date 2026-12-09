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
repository="$PWD"
temporary="$(mktemp -d)"
site="$temporary/site"
address="127.0.0.1:${PORT:-3015}"
origin="https://$address"
if [[ "${DUSK_WIZARD_BROWSER:-}" == 1 ]]; then
  origin="https://127.0.0.1:${WIZARD_TLS_PORT:-3016}"
fi
server=''
writable_directories=''

cleanup() {
  local result=$?
  if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
  if [[ "$result" != 0 ]]; then printf '%s\n' 'Setup wizard fixture failed.' >&2; fi
  if [[ -f "$site/var/setup/state" ]]; then
    cd "$site"
    php -r '
      require "vendor/autoload.php";
      $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
      $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
      foreach (["extension_reviewed_php", "extension_trusted_reference", "extension_catalog", "extension_state", "theme_collection", "theme_identity", "theme_navigation", "content_revision_seo", "content_revision_blocks", "content_revision_terms", "content_terms", "content_trash",
          "content_revisions", "content_translations",
          "content_items", "media_assets",
          "audit_events", "admin_sessions", "user_access", "installation_owner", "users", "schema_migrations"] as $table) {
          $db->executeStatement("DROP TABLE IF EXISTS " . $config->table($table));
      }
    ' || result=1
  fi
  if [[ -n "$writable_directories" ]]; then chmod -R u+w "$site"; fi
  rm -rf -- "$temporary"
  exit "$result"
}
trap cleanup EXIT
report_failure() {
  local line="$1" status=''
  if [[ -f "$temporary/headers" ]]; then
    status="$(awk 'NR == 1 || tolower($0) ~ /^x-dusk-fixture-preflight:/ { gsub(/\r/, ""); print }'       "$temporary/headers" | paste -sd ' ' -)"
  fi
  printf '::error file=scripts/check-setup-wizard.sh,line=%s::Setup fixture step failed. %s\n' "$line" "$status" >&2
}
trap 'report_failure "$LINENO"' ERR

mkdir "$site"
cp -a bin composer.json config migrations public src vendor "$site"
if [[ -f PACKAGE.txt ]]; then cp PACKAGE.txt "$site/"; fi
cd "$site"
mkdir -p -m 0700 var var/setup var/setup/sessions var/identity var/identity/sessions var/identity/rate-limits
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
if ($request->getPathInfo() === '/setup' && is_string($origin)) {
    $result = new SetupWizard(__DIR__, $origin, $stack, $templates)($request);
    if ($result->getStatusCode() === 503) {
        $failures = new \Dusk\Installer\Infrastructure\HostingPreflight(__DIR__)
            ->failures($request, __DIR__ . '/var/setup');
        $result->headers->set('X-Dusk-Fixture-Preflight', implode(',', $failures));
    }
    $result->send();
    return;
}
// Existing static files can be the SAPI script name, so Symfony's path info is not their URL.
$assetPath = parse_url($request->getRequestUri(), PHP_URL_PATH);
if (is_string($assetPath)
    && (str_starts_with($assetPath, '/build/admin/assets/') || in_array($assetPath, [
        '/styles/site.css', '/styles/horizon.css', '/styles/studio.css', '/styles/journal.css',
        '/styles/setup.css', '/styles/admin-core.css', '/styles/product.css', '/styles/product-appearance.js',
    ], true))
) {
    return false;
}
require __DIR__ . '/public/index.php';
PHP
if [[ "${DUSK_WIZARD_BROWSER:-}" == 1 ]]; then
  php "$repository/tests/browser/stage-reviewed-fixture.php" "$site" "$temporary"
fi
chmod -R a-w bin config migrations public src vendor
chmod a-w .
writable_directories=yes
env -u DUSK_DB_HOST -u DUSK_DB_PORT -u DUSK_DB_NAME -u DUSK_DB_USER -u DUSK_DB_PASSWORD -u DUSK_DB_PREFIX \
  DUSK_FIXTURE_ORIGIN="$origin" DUSK_ADMIN_ORIGIN="$origin" php -S "$address" -t public fixture.php >"$temporary/server.log" 2>&1 &
server=$!
if [[ "${DUSK_WIZARD_BROWSER:-}" == 1 ]]; then
  openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=127.0.0.1' \
    -addext 'subjectAltName=IP:127.0.0.1' -keyout "$temporary/key.pem" -out "$temporary/certificate.pem" 2>/dev/null
  pin="$(openssl x509 -in "$temporary/certificate.pem" -pubkey -noout | openssl pkey -pubin -outform der \
    | openssl dgst -sha256 -binary | openssl base64 -A)"
  for fixture in restricted-notice restricted-theme; do
    php -r '
    $archive = new ZipArchive();
    if ($archive->open($argv[1], ZipArchive::CREATE | ZipArchive::EXCL) !== true
        || !$archive->addFile($argv[2], "dusk.json") || !$archive->addFile($argv[3], "LICENSE.txt")
        || !$archive->close()) {
        exit(1);
    }
    ' "$temporary/$fixture.zip" "$repository/examples/$fixture/dusk.json" "$repository/LICENSE"
  done
  jq -n --arg origin "$origin" --arg upstream "http://$address" \
    --arg key "$temporary/key.pem" --arg certificate "$temporary/certificate.pem" --arg pin "$pin" \
    --arg port "$DUSK_DB_PORT" --arg prefix "$DUSK_DB_PREFIX" \
    --arg verifier "$repository/tools/installer/setup-verifier.html" --arg state "$site/var/setup/state" \
    --arg extensionPackage "$temporary/restricted-notice.zip" --arg themePackage "$temporary/restricted-theme.zip" \
    '{$origin,$upstream,$key,$certificate,$pin,$port,$prefix,$verifier,$state,$extensionPackage,$themePackage}' \
    | node "$repository/tests/browser/setup-wizard.mjs"
  if [[ -f PACKAGE.txt ]]; then
    revision="$(sed -n 's/^Source revision: //p' PACKAGE.txt)"
    [[ -d "var/cache/prod/$revision/twig" ]]
  fi
else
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
  if grep -qi '^Set-Cookie:' "$temporary/headers"; then exit 1; fi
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
fi
env -u DUSK_DB_HOST -u DUSK_DB_PORT -u DUSK_DB_NAME -u DUSK_DB_USER -u DUSK_DB_PASSWORD -u DUSK_DB_PREFIX \
  php bin/check-installed
printf 'The internal wizard installed a verified owner and denied replay.\n'
