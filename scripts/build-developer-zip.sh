#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

revision="$(git rev-parse --verify HEAD)"
output_dir="$(pwd)/dist"
archive="$output_dir/dusk-developer-${revision:0:12}.zip"
scratch="$(mktemp -d)"
trap 'rm -rf -- "$scratch"' EXIT

# Use committed sources and install dependencies in isolation from the working tree.
mkdir "$scratch/source"
git archive "$revision" | tar -x -C "$scratch/source"
(
  cd "$scratch/source"
  npm ci
  npm run build
  composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
  composer check-platform-reqs --no-dev

  mkdir "$scratch/frontend-licenses"
  for package in react react-dom scheduler tailwindcss; do
    cp "node_modules/$package/LICENSE" "$scratch/frontend-licenses/$package.txt"
  done
)

mkdir -p "$output_dir"
python3 - "$scratch" "$archive" "$revision" "$(git show -s --format=%ct "$revision")" <<'PY'
from datetime import datetime, timezone
from pathlib import Path
import hashlib
import json
import stat
import sys
import tempfile
import zipfile

scratch, output, revision, timestamp = sys.argv[1:]
source = Path(scratch) / "source"
stamp = datetime.fromtimestamp(int(timestamp), timezone.utc).timetuple()[:6]
roots = ("bin", "config", "migrations", "public", "src", "vendor")
files = [(path.relative_to(source).as_posix(), path)
         for root in roots for path in (source / root).rglob("*") if path.is_file()]
files.extend((name, source / name) for name in ("LICENSE", "composer.json", "composer.lock"))
files.append(("setup-verifier.html", source / "tools/installer/setup-verifier.html"))
files.append(("PLESK-TEST.md", source / "docs/plesk-disposable-test.md"))
files.extend((f"licenses/frontend/{path.name}", path)
             for path in (Path(scratch) / "frontend-licenses").iterdir())

def entry(name, mode):
    info = zipfile.ZipInfo(name, stamp)
    info.create_system = 3
    info.external_attr = (stat.S_IFREG | mode) << 16
    return info

with tempfile.NamedTemporaryFile(dir=Path(output).parent, suffix=".zip.tmp", delete=False) as handle:
    temporary = Path(handle.name)
try:
    with zipfile.ZipFile(temporary, "w") as archive:
        inventory = {}
        for name, path in sorted(files):
            if path.is_symlink():
                raise SystemExit(f"Unexpected symlink in package: {name}")
            mode = 0o755 if name.startswith("bin/") else 0o644
            data = path.read_bytes()
            archive.writestr(entry(name, mode), data, zipfile.ZIP_DEFLATED)
            if name not in ("setup-verifier.html", "PLESK-TEST.md"):
                inventory[name] = [len(data), hashlib.sha256(data).hexdigest()]
        manifest = json.dumps({"schema": 1, "files": inventory}, separators=(",", ":"), sort_keys=True)
        archive.writestr(entry("RELEASE-INTEGRITY.json", 0o644), manifest, zipfile.ZIP_DEFLATED)
        provenance = (
            f"DUSK developer package\nSource revision: {revision}\n"
            f"Corresponding source: https://github.com/Brinkhagen/dusk-cms/tree/{revision}\n"
            "Set the document root to public/. For protected developer verification only.\n"
        )
        archive.writestr(entry("PACKAGE.txt", 0o644), provenance)
    temporary.replace(output)
finally:
    if temporary.exists():
        temporary.unlink()
PY

(cd "$output_dir" && sha256sum "$(basename "$archive")" > "$(basename "$archive").sha256")
printf '%s\n' "$archive"
