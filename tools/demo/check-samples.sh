#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
repository="$PWD"
if [[ "${DUSK_DB_HOST:-}" != 127.0.0.1 || "${DUSK_DB_NAME:-}" != dusk_demo ]]; then
  printf '%s\n' 'Use a disposable local database named dusk_demo.' >&2
  exit 2
fi

scratch="$(mktemp -d)"
chmod 700 "$scratch"
server=''
prefixes=()
cleanup() {
  local result=$?
  if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
  for prefix in "${prefixes[@]}"; do
    DUSK_DB_PREFIX="$prefix" php -r '
      require "vendor/autoload.php";
      $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
      $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
      $db->executeStatement("SET FOREIGN_KEY_CHECKS = 0");
      foreach ($db->createSchemaManager()->listTableNames() as $name) {
          if (str_starts_with($name, $config->prefix)) {
              $db->createSchemaManager()->dropTable($name);
          }
      }
    ' || result=1
  done
  rm -rf -- "$scratch"
  exit "$result"
}
trap cleanup EXIT
export DUSK_DEMO_PROVISION=1
unset DUSK_ALLOW_INDEXING
port="${DUSK_DEMO_TEST_PORT:-4380}"

profiles=(default horizon studio journal forma dusk)
if [[ -n "${DUSK_DEMO_TEST_PROFILE:-}" ]]; then
  case "$DUSK_DEMO_TEST_PROFILE" in
    default|horizon|studio|journal|forma|dusk) profiles=("$DUSK_DEMO_TEST_PROFILE") ;;
    *) exit 2 ;;
  esac
fi

for profile in "${profiles[@]}"; do
  export DUSK_DB_PREFIX="dusk_demo_$(php -r 'echo bin2hex(random_bytes(8));')_"
  prefixes+=("$DUSK_DB_PREFIX")
  site="$scratch/$profile"
  mkdir -m 700 "$site"
  cp -a bin composer.json config migrations public src vendor "$site"
  mkdir -m 700 "$site/var" "$site/var/setup" "$site/var/identity" "$site/var/identity/sessions"     "$site/var/identity/rate-limits"
  token="$(php "$site/bin/issue-setup-token")"
  php -r '
    echo json_encode(["token" => trim(stream_get_contents(STDIN)), "email" => "owner@example.test",
        "password" => "demo-fixture-sample-only-2027"], JSON_THROW_ON_ERROR);
  ' <<<"$token" | php "$site/bin/complete-setup"
  php -r '
    echo json_encode(["email" => "owner@example.test", "password" => "demo-fixture-sample-only-2027"],
        JSON_THROW_ON_ERROR);
  ' >"$scratch/test-owner.json"
  php tools/demo/seed.php "$profile" "$site" <"$scratch/test-owner.json"
  if php tools/demo/seed.php "$profile" "$site" <"$scratch/test-owner.json" 2>/dev/null; then
    printf '%s\n' 'A populated instance accepted a repeated seed.' >&2
    exit 1
  fi
  php tools/demo/export-sample.php "$profile" "$scratch/$profile.zip"
  export DUSK_ADMIN_ORIGIN="https://127.0.0.1:$port"
  php -d display_errors=0 -S "127.0.0.1:$port" -t "$site/public" >"$scratch/php.log" 2>&1 &
  server=$!
  curl --noproxy 127.0.0.1 --fail --silent --retry 5 --retry-connrefused --retry-delay 1 \
    "http://127.0.0.1:$port/health" >/dev/null
  node "$repository/tools/demo/check-sample-site.mjs" \
    "http://127.0.0.1:$port" "$profile" "$repository/tools/demo/content/$profile/site.json" "$scratch/$profile.zip"
  kill "$server"
  wait "$server" 2>/dev/null || true
  server=''
  printf '%s\n' "Verified demo sample $profile over loopback HTTP."
done
