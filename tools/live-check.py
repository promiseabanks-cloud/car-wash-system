"""Compares the live site with the checked-out code. See tools/live-files.php for how to make live.json.

Prints each file that differs and exits 1, or says they match and exits 0.
"""
import argparse
import hashlib
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CODE = ("includes/", "assets/", "templates/", "1904-core.php")


def blob_id(path):
    data = path.read_bytes()
    return hashlib.sha1(b"blob %d\0" % len(data) + data).hexdigest()


def compare(live, base, wanted=lambda name: True):
    local = {p.relative_to(base).as_posix(): p for p in base.rglob("*") if p.is_file() and ".git" not in p.parts}
    local = {name: p for name, p in local.items() if wanted(name)}
    for name in sorted(live.keys() | local.keys()):
        if name not in local:
            yield "only live", name
        elif name not in live:
            yield "only in Git", name
        elif blob_id(local[name]) != live[name]:
            yield "different", name


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("live", type=Path)
    ap.add_argument("--theme", type=Path, help="path to the 1904-solutions-website checkout")
    args = ap.parse_args()
    live = json.loads(args.live.read_text())
    parts = [
        ("plugin", ROOT, lambda n: n.startswith(CODE)),
        ("mu", ROOT / "deployment/wp-content/mu-plugins", lambda n: True),
    ]
    if args.theme:
        parts.append(("theme", args.theme / "theme/1904-solutions", lambda n: True))
    found = [(part, *row) for part, base, wanted in parts for row in compare(live[part], base, wanted)]
    for row in found:
        print("  ".join(row))
    print(f"{len(found)} differences" if found else "Git matches the live site.")
    sys.exit(bool(found))


if __name__ == "__main__":
    main()
