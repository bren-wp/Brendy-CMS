#!/usr/bin/env python3
"""Compare retained plugin ZIP payloads with independently obtained official archives."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import zipfile

PACKAGES = (
    ("classic-editor.1.7.0.zip", "classic-editor/classic-editor.php", "1.7.0", True),
    ("contact-form-7.6.2.6.zip", "contact-form-7/wp-contact-form-7.php", "6.2.6", True),
    ("litespeed-cache.7.9.5.zip", "litespeed-cache/litespeed-cache.php", "7.9.5", False),
)


def inventory(path, entrypoint, version):
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 20 * 1024 * 1024:
        raise ValueError(f"Invalid plugin ZIP: {path.name}")
    result, seen, total = {}, set(), 0
    slug = entrypoint.split("/")[0]
    with zipfile.ZipFile(path) as archive:
        members = archive.infolist()
        if not 1 <= len(members) <= 10000:
            raise ValueError("Invalid archive entry count")
        for member in members:
            name = member.filename
            parts = name.rstrip("/").split("/")
            key = name.rstrip("/").casefold()
            mode = stat.S_IFMT(member.external_attr >> 16)
            total += member.file_size
            if (parts[0] != slug or any(part in {"", ".", ".."} for part in parts)
                    or "\\" in name or ":" in name or key in seen
                    or any(ord(char) < 32 or ord(char) == 127 for char in name)
                    or mode not in (0, stat.S_IFDIR, stat.S_IFREG)
                    or member.flag_bits & 1 or member.file_size > 64 * 1024 * 1024
                    or total > 128 * 1024 * 1024):
                raise ValueError(f"Unsafe plugin archive member: {name}")
            seen.add(key)
            if member.is_dir():
                continue
            with archive.open(member) as stream:
                result[name] = hashlib.file_digest(stream, "sha256").hexdigest()
        if entrypoint not in result:
            raise ValueError("Plugin entry point missing")
        with archive.open(entrypoint) as stream:
            header = stream.read(8192).decode("utf-8-sig")
        if not re.search(r"^\s*[*#]?\s*Version:\s*" + re.escape(version) + r"\s*$", header, re.M | re.I):
            raise ValueError("Plugin version mismatch")
    files = {name.casefold() for name in result}
    if any("/".join(name.split("/")[:i]) in files for name in seen for i in range(1,len(name.split("/")))):
        raise ValueError("Plugin archive file/directory conflict")
    return result


def compare(retained, official, entrypoint, version):
    original = inventory(retained, entrypoint, version)
    upstream = inventory(official, entrypoint, version)
    if original != upstream:
        raise ValueError(f"Official payload differs: {retained.name}")
    with retained.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    print(f"PASS official plugin payload {retained.name}: {len(original)} files; retained SHA-256 {digest}", flush=True)
    return digest


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("retained", type=Path)
    parser.add_argument("official", type=Path)
    parser.add_argument("report", type=Path)
    args = parser.parse_args()
    result = []
    for filename, entrypoint, version, activate in PACKAGES:
        path = (args.retained / filename).resolve(strict=True)
        digest = compare(path, args.official / filename, entrypoint, version)
        result.append(dict(path=str(path), sha256=digest, entrypoint=entrypoint, version=version, activate=activate))
    with args.report.open("x", encoding="utf-8") as stream:
        json.dump(result, stream, indent=2)


if __name__ == "__main__":
    main()
