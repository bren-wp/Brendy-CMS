#!/usr/bin/env python3
"""Verify pinned official optional plugin ZIPs before disposable staging acceptance."""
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


# CI #132 independently compared every retained file with the official distribution.
# Pin the retained ZIP bytes; a repacked upstream archive requires explicit review.
PINNED_SHA256 = {
    "classic-editor.1.7.0.zip": "7cc7799b0b7d820fbb7528dbff8027c736e52513992416cb37279f44d3d9dd77",
    "contact-form-7.6.2.6.zip": "888061ac9498860ea6576ef1f82548e2ecbf55bb8dfaa0631f16149605d1247a",
    "litespeed-cache.7.9.5.zip": "2d3b9ae6055b39ef26417984788daa9d4032deac3db9427062bfd3136d82437a"
}


def verify_pinned(path, entrypoint, version, expected):
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 20 * 1024 * 1024:
        raise ValueError(f"Invalid plugin ZIP: {path.name}")
    if not re.fullmatch(r"[0-9a-f]{64}", expected):
        raise ValueError("Invalid pinned SHA-256")
    with path.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    if digest != expected:
        raise ValueError(f"Pinned official archive differs: {path.name}")
    files = inventory(path, entrypoint, version)
    print(f"PASS pinned official plugin {path.name}: {len(files)} files; SHA-256 {digest}", flush=True)
    return digest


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
    parser.add_argument("official", type=Path)
    parser.add_argument("report", type=Path)
    args = parser.parse_args()
    result = []
    for filename, entrypoint, version, activate in PACKAGES:
        path = (args.official / filename).absolute()
        digest = verify_pinned(path, entrypoint, version, PINNED_SHA256[filename])
        result.append(dict(path=str(path), sha256=digest, entrypoint=entrypoint, version=version, activate=activate))
    with args.report.open("x", encoding="utf-8") as stream:
        json.dump(result, stream, indent=2)


if __name__ == "__main__":
    main()
