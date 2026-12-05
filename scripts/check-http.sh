#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

scratch="$(mktemp -d)"
address="127.0.0.1:${PORT:-3001}"
base="http://$address"

# Exercise the production default even if the caller has a development environment.
env -u APP_ENV APP_DEBUG=1 php -d display_errors=0 -d expose_php=0 \
  -S "$address" -t public public/index.php >"$scratch/server.log" 2>&1 &
server_pid=$!

cleanup() {
  local result=$?
  kill "$server_pid" 2>/dev/null || true
  wait "$server_pid" 2>/dev/null || true
  if (( result != 0 )); then
    printf '%s\n' 'Production HTTP fixture failed.' >&2
  fi
  rm -r -- "$scratch"
}
trap cleanup EXIT

request() {
  curl --silent --show-error --max-time 5 \
    --dump-header "$scratch/headers" --output "$scratch/body" --write-out '%{http_code}' "$@"
}

status="$(request --retry 5 --retry-connrefused --retry-delay 1 "$base/health")"
kill -0 "$server_pid"
[[ "$status" == 200 ]]
[[ "$(cat "$scratch/body")" == '{"status":"ok"}' ]]
grep -qi '^Content-Type: application/json' "$scratch/headers"
grep -qi '^Cache-Control: .*no-store' "$scratch/headers"
grep -qi '^X-Content-Type-Options: nosniff' "$scratch/headers"
grep -qi '^Content-Security-Policy:' "$scratch/headers"
if grep -qiE '^(X-Powered-By|Set-Cookie):' "$scratch/headers"; then
  exit 1
fi

[[ "$(request --head "$base/health")" == 200 ]]
[[ "$(request --request POST "$base/health")" == 405 ]]
grep -qi '^Allow: GET, HEAD' "$scratch/headers"
for path in / /setup /composer.json /config/services.php /vendor/autoload.php /bin/complete-setup /var/setup/state /var/setup/database.json /.env /.git/config; do
  [[ "$(request "$base$path")" == 404 ]]
  if grep -qiE 'No route found|RouterListener\.php|stack trace' "$scratch/body"; then
    exit 1
  fi
done

printf 'GET /health returned HTTP %s with {"status":"ok"}; HEAD, 405 and private-path 404 checks passed.\n' "$status"
