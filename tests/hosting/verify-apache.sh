#!/usr/bin/env bash
set -euo pipefail

chown www-data:www-data /srv/dusk/var
chmod 0700 /srv/dusk/var
apache2ctl start
cleanup() {
  local result=$?
  if (( result != 0 )); then
    cat /tmp/dusk-apache-error.log >&2 || true
  fi
  apache2ctl stop
}
trap cleanup EXIT
base='http://127.0.0.1'

[[ "$(curl -fsS --retry 5 --retry-connrefused --retry-delay 1 --max-time 5 "$base/health")" == '{"status":"ok"}' ]]
[[ "$(curl -fsS --max-time 5 -H "X-Forwarded-Proto: https" "$base/__dusk_fixture_preflight.php")" == '{"sapi":"apache2handler","missing":[],"hostFailures":["https_required"]}' ]]
admin="$(curl -fsS --max-time 5 "$base/build/admin/index.html")"
for extension in js css; do
  asset="$(grep -oE "\./assets/index-[A-Za-z0-9_-]+\.$extension" <<< "$admin")"
  curl -fsS --max-time 5 "$base/build/admin/${asset#./}" > /dev/null
done
for path in /config/services.php /composer.lock /vendor/autoload.php /fixture-requirements.php /.env /.git/config; do
  [[ "$(curl -sS --max-time 5 -o /dev/null -w '%{http_code}' "$base$path")" == 404 ]]
done
printf 'Packaged Apache health, web SAPI capabilities, admin assets and private-path isolation verified.\n'
