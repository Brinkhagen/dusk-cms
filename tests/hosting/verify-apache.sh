#!/usr/bin/env bash
set -euo pipefail

chown www-data:www-data /srv/dusk/var
chmod 0700 /srv/dusk/var
install -d -m 0700 /tmp/dusk-fixture-tls
openssl req -x509 -newkey rsa:2048 -noenc -days 1 -subj '/CN=localhost' \
  -addext 'subjectAltName=IP:127.0.0.1' \
  -keyout /tmp/dusk-fixture-tls/localhost.key -out /tmp/dusk-fixture-tls/localhost.crt \
  >/dev/null 2>&1
chmod 0600 /tmp/dusk-fixture-tls/localhost.key
a2enmod ssl >/dev/null
sapi="${DUSK_FIXTURE_SAPI:-apache2handler}"
if [[ "$sapi" == fpm-fcgi ]]; then
  a2enmod proxy_fcgi
  php-fpm --fpm-config /tmp/dusk-fpm.conf --daemonize
fi
apache2ctl start
cleanup() {
  local result=$?
  if (( result != 0 )); then
    cat /tmp/dusk-apache-error.log >&2 || true
    if [[ -f /tmp/dusk-fpm.log ]]; then cat /tmp/dusk-fpm.log >&2; fi
  fi
  apache2ctl stop
  if [[ -f /tmp/dusk-fpm.pid ]]; then kill "$(cat /tmp/dusk-fpm.pid)"; fi
}
trap cleanup EXIT
http='http://127.0.0.1'
https='https://127.0.0.1'
probe='/__dusk_fixture_preflight.php'
request=(curl --fail --silent --show-error --noproxy 127.0.0.1 --max-time 5
    --cacert /tmp/dusk-fixture-tls/localhost.crt)
expected='{"sapi":"%s","missing":[],"hostFailures":%s}'

[[ "$("${request[@]}" --retry 5 --retry-connrefused --retry-delay 1 "$http/health")" == '{"status":"ok"}' ]]
[[ "$("${request[@]}" -H 'X-Forwarded-Proto: https' "$http$probe")" == \
  "$(printf "$expected" "$sapi" '["https_required"]')" ]]
[[ "$("${request[@]}" "$https/health")" == '{"status":"ok"}' ]]
[[ "$("${request[@]}" -H 'X-Forwarded-Proto: http' "$https$probe")" == "$(printf "$expected" "$sapi" '[]')" ]]
admin="$("${request[@]}" "$https/build/admin/index.html")"
for extension in js css; do
  asset="$(grep -oE "\./assets/index-[A-Za-z0-9_-]+\.$extension" <<< "$admin")"
  "${request[@]}" "$https/build/admin/${asset#./}" > /dev/null
done
for path in /config/services.php /composer.lock /vendor/autoload.php /fixture-requirements.php /.env /.git/config; do
  [[ "$(curl -sS --noproxy 127.0.0.1 --max-time 5 --cacert /tmp/dusk-fixture-tls/localhost.crt \
    -o /dev/null -w '%{http_code}' "$https$path")" == 404 ]]
done
printf 'Packaged Apache HTTP and HTTPS health, web SAPI capabilities, admin assets and private-path isolation verified.\n'
