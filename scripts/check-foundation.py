#!/usr/bin/env python3
"""Check required foundation files, simple local Markdown links and branding XML."""
from pathlib import Path
import re
import sys
from urllib.parse import unquote, urlsplit
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
REQUIRED = (
    "README.md", "LICENSE", "AGENTS.md", "ARCHITECTURE.md", "DESIGN.md",
    "ROADMAP.md", "SECURITY.md", "CONTRIBUTING.md", "CODE_OF_CONDUCT.md",
    "docs/database.md", "docs/security-architecture.md", "docs/extensions.md",
    "docs/legacy.md", "docs/deployment.md", "docs/modules.md",
    "docs/marketplace.md", "docs/decisions.md", "docs/engineering.md",
    "docs/codex-cloud.md", "docs/funding.md",
    "assets/branding/logo.svg", "assets/branding/banner.svg",
    "scripts/setup-dev.sh", "scripts/check-platform.php",
    "src/Shared/Infrastructure/Platform/RuntimeRequirements.php", "tests/platform-requirements.php",
    ".github/ISSUE_TEMPLATE/config.yml", ".github/pull_request_template.md",
)


def main() -> int:
    errors: list[str] = []
    for name in REQUIRED:
        path = ROOT / name
        if not path.is_file() or path.stat().st_size == 0:
            errors.append(f"Missing or empty required file: {name}")

    documents = sorted(ROOT.glob("*.md")) + sorted((ROOT / "docs").rglob("*.md"))
    for document in documents:
        content = document.read_text(encoding="utf-8")
        content = re.sub(r"```[^\n]*\n.*?\n```", "", content, flags=re.S)
        targets = re.findall(r"\]\(([^\s)]+)\)", content)
        targets += re.findall(r'\bsrc="([^"]+)"', content)
        for target in targets:
            uri = urlsplit(target)
            if uri.scheme or uri.netloc or not uri.path:
                continue
            resolved = (document.parent / unquote(uri.path)).resolve()
            if not resolved.is_relative_to(ROOT) or not resolved.exists():
                errors.append(f"{document.relative_to(ROOT)}: invalid local link {target}")

    for asset in (ROOT / "assets" / "branding").glob("*.svg"):
        try:
            root = ET.parse(asset).getroot()
            if root.tag != "{http://www.w3.org/2000/svg}svg":
                errors.append(f"{asset.relative_to(ROOT)}: not an SVG root")
        except ET.ParseError as exc:
            errors.append(f"{asset.relative_to(ROOT)}: {exc}")

    for error in errors:
        print(error, file=sys.stderr)
    if errors:
        return 1
    print(f"Foundation checks passed ({len(REQUIRED)} required files, {len(documents)} Markdown documents).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
