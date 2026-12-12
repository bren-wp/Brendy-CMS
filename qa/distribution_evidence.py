#!/usr/bin/env python3
"""Bind a complete candidate to staging without Actions artifact storage."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import zipfile


def file_hash(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate JSON key: {key}")
        result[key] = value
    return result


def verify_members(package, info):
    """Independently verify the manifest's claims about the actual ZIP members."""
    files = info.get("files")
    count = info.get("file_count")
    if (type(info.get("schema")) is not int or info["schema"] != 1
            or not isinstance(files, dict) or type(count) is not int
            or count != len(files) or count < 1
            or any(not isinstance(value, str) or not re.fullmatch(r"[0-9a-f]{64}", value)
                   for value in files.values())):
        raise ValueError("Invalid distribution member metadata")
    try:
        with zipfile.ZipFile(package) as archive:
            members = archive.infolist()
            if (len(members) != count or len({member.filename for member in members}) != count
                    or {member.filename for member in members} != set(files)
                    or any(member.is_dir() for member in members)):
                raise ValueError("ZIP member listing differs from distribution manifest")
            seen = set()
            for member in members:
                name = member.filename
                parts = name.split("/")
                key = name.casefold()
                mode = stat.S_IFMT(member.external_attr >> 16)
                if (any(part in {"", ".", ".."} for part in parts)
                        or "\\" in name or ":" in name or key in seen
                        or any(ord(char) < 32 or ord(char) == 127 for char in name)
                        or member.orig_filename != name
                        or mode not in (0, stat.S_IFREG) or member.flag_bits & 1):
                    raise ValueError(f"Unsafe distribution ZIP member: {name}")
                seen.add(key)
            if any("/".join(name.split("/")[:i]) in seen
                   for name in seen for i in range(1, len(name.split("/")))):
                raise ValueError("ZIP file/directory conflict")
            for member in members:
                with archive.open(member) as stream:
                    actual = hashlib.file_digest(stream, "sha256").hexdigest()
                if actual != files[member.filename]:
                    raise ValueError(f"ZIP member checksum mismatch: {member.filename}")
    except (zipfile.BadZipFile, RuntimeError, NotImplementedError) as error:
        raise ValueError("Invalid distribution ZIP") from error

def evidence(directory):
    directory = Path(directory)
    metadata = directory / "distribution-manifest.json"
    if not metadata.is_file() or metadata.is_symlink():
        raise ValueError("Missing or unsafe distribution manifest")
    info = json.loads(metadata.read_text(encoding="utf-8"), object_pairs_hook=unique_object)
    if not isinstance(info, dict):
        raise ValueError("Invalid distribution manifest")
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
            or type(info["size_bytes"]) is not int
            or info["size_bytes"] != entries[name].stat().st_size
            or info["channel"] != "development" or info["package_type"] != "FULL"):
        raise ValueError("Package metadata mismatch")
    package_line = f"{package_hash}  {name}\n"
    if entries[name + ".sha256"].read_bytes() != package_line.encode("ascii"):
        raise ValueError("Package sidecar mismatch")
    sums = package_line + f"{hashes[metadata.name]}  {metadata.name}\n"
    if entries["SHA256SUMS.txt"].read_bytes() != sums.encode("ascii"):
        raise ValueError("Distribution checksums mismatch")
    verify_members(entries[name], info)
    listing = "".join(f"{hashes[item]}  {item}\n" for item in sorted(hashes))
    return hashlib.sha256(listing.encode("ascii")).hexdigest()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    args = parser.parse_args()
    print(evidence(args.directory))
