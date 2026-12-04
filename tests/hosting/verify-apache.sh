#!/usr/bin/env bash
set -euo pipefail

chown www-data:www-data /srv/dusk/var
chmod 0700 /srv/dusk/var
install -d -o www-data -g www-data -m 0700 /srv/dusk/var/setup /srv/dusk/var/setup/sessions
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
headers="$(mktemp)"
unissued='aaaaaaaaaaaaaaaaaaaaaaaaaa'
[[ "$("${request[@]}" --cookie "__Host-DuskSetup=$unissued" --dump-header "$headers" \
  "$https$probe?session=1")" == '{"session":"active"}' ]]
cookie="$(grep -i '^Set-Cookie: __Host-DuskSetup=' "$headers" | tr -d '\r')"
if [[ "$cookie" == *"=$unissued;"* ]]; then exit 1; fi
for attribute in 'path=/' 'secure' 'httponly' 'samesite=strict'; do
  grep -qiE "(^|; )[[:space:]]*$attribute(;|$)" <<< "$cookie"
done
if grep -qiE '(^|; )domain=' <<< "$cookie"; then exit 1; fi
[[ "$(curl -sS --noproxy 127.0.0.1 --max-time 5 -H 'X-Forwarded-Proto: https' -D "$headers" \
  -o /dev/null -w '%{http_code}' "$http$probe?session=1")" == 403 ]]
if grep -qi '^Set-Cookie:' "$headers"; then exit 1; fi
rm "$headers"
admin="$("${request[@]}" "$https/build/admin/index.html")"
for extension in js css; do
  asset="$(grep -oE "\./assets/index-[A-Za-z0-9_-]+\.$extension" <<< "$admin")"
  "${request[@]}" "$https/build/admin/${asset#./}" > /dev/null
done
for path in /setup /config/services.php /composer.lock /vendor/autoload.php /src/Shared/Infrastructure/Platform/RuntimeRequirements.php /.env /.git/config; do
  [[ "$(curl -sS --noproxy 127.0.0.1 --max-time 5 --cacert /tmp/dusk-fixture-tls/localhost.crt \
    -o /dev/null -w '%{http_code}' "$https$path")" == 404 ]]
done
printf 'Packaged Apache HTTP and HTTPS health, web SAPI capabilities, secure setup cookies, admin assets and private-path isolation verified.\n'
