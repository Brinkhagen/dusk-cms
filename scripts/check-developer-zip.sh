#!/usr/bin/env bash
set -euo pipefail

archive="$(realpath "${1:?Pass the developer ZIP to verify.}")"
scratch="$(mktemp -d)"
server_pid=''
cleanup() {
  local result=$?
  if [[ -n "$server_pid" ]]; then
    kill "$server_pid" 2>/dev/null || true
    wait "$server_pid" 2>/dev/null || true
  fi
  if (( result != 0 )); then
    printf '%s\n' 'Developer ZIP verification failed.' >&2
  fi
  rm -rf -- "$scratch"
}
trap cleanup EXIT

(cd "$(dirname "$archive")" && sha256sum --check "$(basename "$archive").sha256")
python3 -m zipfile -e "$archive" "$scratch/site"
cd "$scratch/site"
[[ -f public/index.php ]]
[[ -f setup-verifier.html ]]
[[ -f PLESK-TEST.md ]]
for stylesheet in site horizon studio journal; do
  [[ -f "public/styles/$stylesheet.css" ]]
done
for profile in horizon studio journal; do
  [[ -f "src/Theme/Presentation/templates/$profile/home.html.twig" ]]
  [[ -f "src/Theme/Presentation/templates/$profile/posts.html.twig" ]]
  [[ -f "src/Theme/Presentation/templates/$profile/document.html.twig" ]]
done
revision="$(sed -n 's/^Source revision: //p' PACKAGE.txt)"
[[ "$revision" =~ ^[0-9a-f]{40}$ ]]
php -r '
  require "vendor/autoload.php";
  exit(basename(new Dusk\Kernel\Kernel()->getCacheDir()) === $argv[1] ? 0 : 1);
' -- "$revision"
php -r '
  require "vendor/autoload.php";
  exit(new Dusk\Maintenance\Infrastructure\ReleaseIntegrity(getcwd())->check()["state"] === "verified" ? 0 : 1);
'
for path in .git .env node_modules vendor/bin/phpunit; do
  [[ ! -e "$path" ]]
done

address="127.0.0.1:${PORT:-4173}"
env -u APP_ENV php -d display_errors=0 -d expose_php=0 -S "$address" -t public >"$scratch/server.log" 2>&1 &
server_pid=$!
base="http://$address"

[[ "$(curl -fsS --retry 5 --retry-connrefused --retry-delay 1 --max-time 5 "$base/health")" == '{"status":"ok"}' ]]
kill -0 "$server_pid"
admin="$(curl -fsS --max-time 5 "$base/build/admin/index.html")"
for extension in js css; do
  asset="$(grep -oE "\./assets/index-[A-Za-z0-9_-]+\.$extension" <<< "$admin")"
  curl -fsS --max-time 5 "$base/build/admin/${asset#./}" > /dev/null
done
for path in /setup /config/services.php /composer.lock /vendor/autoload.php /setup-verifier.html /PLESK-TEST.md /RELEASE-INTEGRITY.json /.env /.git/config; do
  [[ "$(curl -sS --max-time 5 -o /dev/null -w '%{http_code}' "$base$path")" == 404 ]]
done
printf 'Packaged PHP health, admin assets and private-path isolation verified.\n'
