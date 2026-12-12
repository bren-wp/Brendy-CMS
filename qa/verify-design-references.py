#!/usr/bin/env python3
"""Verify the original owner-supplied design references, not implementation parity."""
import hashlib
import json
from pathlib import Path
import re
import struct
import sys


def verify(root):
    root = Path(root)
    if root.is_symlink() or not root.is_dir():
        raise ValueError("Invalid reference directory")
    manifest = root / "manifest.json"
    if manifest.is_symlink() or not manifest.is_file():
        raise ValueError("Missing original reference manifest")
    rows = json.loads(manifest.read_text(encoding="utf-8"))
    if not isinstance(rows, list) or len(rows) != 60:
        raise ValueError("Expected exactly 60 original reference entries")
    names = set()
    for number, row in enumerate(rows, 1):
        name = row["datoteka"]
        if (row["broj"] != number or not isinstance(name, str)
                or not re.fullmatch(r"[0-9]{2}-[a-z-]+/[0-9]{2}-[a-z-]+\.png", name)
                or not name.split("/")[1].startswith(f"{number:02d}-")
                or name in names or row["dimenzije"] != "1600 × 1000"):
            raise ValueError("Invalid original reference entry")
        folder, filename = name.split("/")
        path = root / folder / filename
        if (path.parent.is_symlink() or path.is_symlink() or not path.is_file()
                or not 0 < path.stat().st_size <= 12 * 1024 * 1024):
            raise ValueError("Missing or unsafe original PNG")
        data = path.read_bytes()
        if (data[:16] != b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR"
                or struct.unpack(">II", data[16:24]) != (1600, 1000)
                or hashlib.sha256(data).hexdigest() != row["sha256"]):
            raise ValueError("Original PNG differs: " + name)
        names.add(name)
    found = {p.relative_to(root).as_posix() for p in root.rglob("*.png")}
    if found != names or len({name.split("/")[0] for name in names}) != 16:
        raise ValueError("Unexpected original PNG inventory")
    print("Original design references: 60/60 SHA-256 and dimensions verified; no visual acceptance claim.")


if __name__ == "__main__":
    verify(sys.argv[1])
