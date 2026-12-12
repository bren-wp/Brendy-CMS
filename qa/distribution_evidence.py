#!/usr/bin/env python3
"""Bind a complete candidate to staging without Actions artifact storage."""
import argparse
import hashlib
import json
from pathlib import Path
import re


def file_hash(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def evidence(directory):
    directory = Path(directory)
    metadata = directory / "distribution-manifest.json"
    if not metadata.is_file() or metadata.is_symlink():
        raise ValueError("Missing or unsafe distribution manifest")
    info = json.loads(metadata.read_text(encoding="utf-8"))
    version = info["version"]
    if not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Invalid distribution version")
    name = f"Brendy-CMS-{version}-development-hr.zip"
    expected = {name, name + ".sha256", metadata.name, "SHA256SUMS.txt"}
    entries = {path.name: path for path in directory.iterdir()}
    if set(entries) != expected or any(path.is_symlink() or not path.is_file() for path in entries.values()):
        raise ValueError("Unexpected candidate files")
    hashes = {name: file_hash(path) for name, path in entries.items()}
    package_hash = hashes[name]
    if (info["filename"] != name or info["sha256"] != package_hash
            or info["size_bytes"] != entries[name].stat().st_size
            or info["channel"] != "development" or info["package_type"] != "FULL"):
        raise ValueError("Package metadata mismatch")
    package_line = f"{package_hash}  {name}\n"
    if entries[name + ".sha256"].read_bytes() != package_line.encode("ascii"):
        raise ValueError("Package sidecar mismatch")
    sums = package_line + f"{hashes[metadata.name]}  {metadata.name}\n"
    if entries["SHA256SUMS.txt"].read_bytes() != sums.encode("ascii"):
        raise ValueError("Distribution checksums mismatch")
    listing = "".join(f"{hashes[item]}  {item}\n" for item in sorted(hashes))
    return hashlib.sha256(listing.encode("ascii")).hexdigest()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    args = parser.parse_args()
    print(evidence(args.directory))
