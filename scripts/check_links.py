#!/usr/bin/env python3
"""Verify that every internal href/src in the HTML files resolves to a real file."""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SKIP_PREFIXES = ("http://", "https://", "mailto:", "tel:", "#", "data:")

pattern = re.compile(r'(?:href|src)="([^"]+)"')

broken = []
for html in ROOT.glob("*.php"):
    text = html.read_text(encoding="utf-8")
    for target in pattern.findall(text):
        if target.startswith(SKIP_PREFIXES):
            continue
        path = target.split("#", 1)[0].split("?", 1)[0]
        if not path:
            continue
        if not (ROOT / path).exists():
            broken.append(f"{html.name}: {target}")

if broken:
    print("Broken internal links:")
    print("\n".join(f"  - {b}" for b in broken))
    sys.exit(1)

print("All internal links resolve.")
