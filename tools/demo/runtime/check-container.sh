#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../../.."
image="${1:?Pass the locally verified demo image ID.}"
[[ "$image" =~ ^sha256:[a-f0-9]{64}$ ]]
command -v docker >/dev/null
scratch="$(mktemp -d)"
gateway=''
operator=''
cleanup() {
  local result=$? unmounted=1
  if [[ -n "$gateway" ]]; then kill "$gateway" 2>/dev/null || true; wait "$gateway" 2>/dev/null || true; fi
  if [[ -n "$operator" ]]; then sudo -n kill "$operator" 2>/dev/null || true; wait "$operator" 2>/dev/null || true; fi
  if sudo -n test -s "$scratch/private/quota.key"; then
    pool="$(sudo -n python3 -c 'import hashlib,sys; print(hashlib.sha256(b"dusk-demo-container-pool\0"+open(sys.argv[1],"rb").read()).hexdigest()[:12])' "$scratch/private/quota.key")"
    mapfile -t instances < <(sudo -n docker ps -aq --filter "label=org.dusk.demo.pool=$pool")
    if (( ${#instances[@]} > 0 )); then sudo -n docker rm -f -v "${instances[@]}" >/dev/null || result=1; fi
  fi
  if [[ -d "$scratch/run/sites" ]]; then
    for target in "$scratch"/run/sites/*; do
      if mountpoint -q "$target" && ! sudo -n umount -- "$target"; then
        result=1
        unmounted=0
      fi
    done
  fi
  if (( unmounted )) && ! mountpoint -q "$scratch"; then sudo -n rm -rf -- "$scratch"; fi
  exit "$result"
}
trap cleanup EXIT
sudo -n python3 tools/demo/runtime/demo_operator.py --private "$scratch/private" --run "$scratch/run" \
  --image "$image" --domain demo.test --gateway-gid "$(id -g)" --previews &
operator=$!
for ((attempt=0; attempt<60; attempt++)); do
  if [[ -S "$scratch/run/broker.sock" ]]; then break; fi
  kill -0 "$operator"
  sleep .5
done
[[ -S "$scratch/run/broker.sock" ]]
python3 tools/demo/runtime/gateway.py --socket "$scratch/gateway.sock" --run "$scratch/run" --domain demo.test &
gateway=$!
for ((attempt=0; attempt<20; attempt++)); do
  if [[ -S "$scratch/gateway.sock" ]]; then break; fi
  kill -0 "$gateway"
  sleep .25
done
python3 tools/demo/runtime/check-container.py "$scratch/gateway.sock" "$scratch/private" "$scratch/run"
