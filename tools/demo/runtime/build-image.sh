#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../../.."
archive="$(realpath "${1:?Pass the verified developer ZIP.}")"
revision="$(git rev-parse --verify HEAD)"
[[ "$revision" =~ ^[0-9a-f]{40}$ ]]
[[ "$(basename "$archive")" == "dusk-developer-${revision:0:12}.zip" ]]
(cd "$(dirname "$archive")" && sha256sum --check "$(basename "$archive").sha256")
context="$(mktemp -d)"
trap 'rm -rf -- "$context"' EXIT
python3 -m zipfile -e "$archive" "$context/package"
[[ "$(sed -n 's/^Source revision: //p' "$context/package/PACKAGE.txt")" == "$revision" ]]
mkdir "$context/samples"
cp -a tools/demo/{SampleSite.php,seed.php,content} "$context/samples"
cp tools/demo/runtime/{Dockerfile,apache.conf,instance.sh} "$context/"
docker build --platform linux/amd64 --tag "dusk-demo:${revision:0:12}" "$context"
docker image inspect --format '{{.Id}}' "dusk-demo:${revision:0:12}"
