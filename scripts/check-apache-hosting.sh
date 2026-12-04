#!/usr/bin/env bash
set -euo pipefail

archive="$(realpath "${1:?Pass the developer ZIP to verify.}")"
case "${2:-mod-php}" in
  mod-php) dockerfile=tests/hosting/Dockerfile ;;
  fpm) dockerfile=tests/hosting/Dockerfile.fpm ;;
  *) echo 'Expected mod-php or fpm.' >&2; exit 2 ;;
esac
cd "$(dirname "${BASH_SOURCE[0]}")/.."
(cd "$(dirname "$archive")" && sha256sum --check "$(basename "$archive").sha256")

scratch="$(mktemp -d)"
trap 'rm -rf -- "$scratch"' EXIT

(
  # The scratch parent remains private; Apache's worker needs read access inside the bind mount.
  umask 022
  python3 -m zipfile -e "$archive" "$scratch/site"
  mkdir "$scratch/site/var"
  install -m 0644 tests/hosting/web-probe.php "$scratch/site/public/__dusk_fixture_preflight.php"
  install -m 0644 tools/platform/requirements.php "$scratch/site/fixture-requirements.php"
)

docker buildx build --progress plain --no-cache --output type=cacheonly \
  --file "$dockerfile" --build-context "package=$scratch/site" tests/hosting
