#!/usr/bin/env bash
# Run from any working directory inside an isolated, trusted development checkout.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

for command in php composer node npm python3 git; do
  command -v "$command" >/dev/null 2>&1 || { printf 'Missing prerequisite: %s\n' "$command" >&2; exit 1; }
done

php scripts/check-platform.php
node -e 'if (Number(process.versions.node.split(".")[0]) !== 24) { console.error("Node.js 24 LTS is required for the initial development target."); process.exit(1); }'
composer --version
python3 scripts/check-foundation.py
php tests/platform-requirements.php

if [[ -f composer.json ]]; then
  [[ -f composer.lock ]] || { echo "composer.lock required; generate and review it in a development task." >&2; exit 1; }
  composer validate --strict
  composer install --no-interaction --prefer-dist
fi

if [[ -f package.json ]]; then
  [[ -f package-lock.json ]] || { echo "package-lock.json required; generate and review it in a development task." >&2; exit 1; }
  npm ci
fi

if [[ ! -f composer.json && ! -f package.json ]]; then
  echo "Foundation phase: no application dependencies to install yet."
fi
echo "DUSK development prerequisites and available foundation checks passed."
