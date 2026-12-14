"""Validate an unused checkout and optionally build a cPanel archive."""
import json
import sys
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile

root = Path(__file__).resolve().parents[1]
expected = set(json.loads((root / "tests/distribution.json").read_text()))
actual = set()
for folder in ("data", "public", "src"):
    base = root / folder
    if base.is_symlink():
        sys.exit("Linked directory refused")
    for path in base.rglob("*"):
        name = path.relative_to(root).as_posix()
        if path.is_symlink():
            sys.exit("Linked file refused")
        if path.is_file():
            if name.startswith(("data/", "public/uploads/")) and name not in {
                "data/.htaccess", "public/uploads/.htaccess", "public/uploads/.gitkeep"
            }:
                sys.exit("Runtime data present. Use a fresh checkout.")
            actual.add(name)
if actual != expected:
    sys.exit("Distribution differs from tests/distribution.json")
rules = (root / "public/uploads/.htaccess").read_text()
if 'Content-Security-Policy "sandbox ' not in rules or 'Require all denied' not in rules:
    sys.exit("Missing upload restrictions")
files = sorted(actual | {"LICENSE", "PRISM-LICENSE.txt", "SETUP.md", "SECURITY.md"})
if any((root / name).is_symlink() or not (root / name).is_file() for name in files):
    sys.exit("Missing or linked distribution file")
if len(sys.argv) == 2:
    with ZipFile(sys.argv[1], "x", ZIP_DEFLATED) as archive:
        for name in files:
            archive.write(root / name, name)
print(f"Distribution checked ({len(files)} files)")
