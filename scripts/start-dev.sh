#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ ! -r vendor/autoload.php ]]; then
  echo 'Run bash scripts/setup-dev.sh to install the locked dependencies first.' >&2
  exit 1
fi

export APP_ENV=dev
exec php -d display_errors=0 -d expose_php=0 -S "127.0.0.1:${PORT:-3000}" -t public public/index.php
