#!/usr/bin/env python3
"""Separate the exact installation manifest from repository-only files."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

ROOT_METADATA = {
    ".gitattributes", ".gitignore", "AGENTS.md", "README.md", "CHANGELOG.md", "LICENSE",
    "classic-editor.1.7.0.zip", "contact-form-7.6.2.6.zip", "litespeed-cache.7.9.5.zip",
}
DEV_DIRECTORIES = {".github", "qa", "tools"}


def repository_root(root):
    try:
        top = subprocess.check_output(
            ["git", "-C", str(root), "rev-parse", "--show-toplevel"],
            text=True, stderr=subprocess.DEVNULL,
        ).strip()
        return Path(top).resolve() == Path(root).resolve()
    except subprocess.CalledProcessError:
        return False


def tracked_distribution(root, manifest):
    root = Path(root).resolve(strict=True)
    names = subprocess.check_output(
        ["git", "-C", str(root), "ls-files", "-z", "--", "."]
    ).decode("utf-8").split("\0")
    tracked = {name for name in names if name}
    if repository_root(root):
        tracked = {name for name in tracked if name not in ROOT_METADATA
                   and name.split("/", 1)[0] not in DEV_DIRECTORIES}
    expected = set(manifest["files"])
    if tracked != expected:
        raise ValueError(f"Tracked installation mismatch: missing={sorted(expected-tracked)[:10]}, extra={sorted(tracked-expected)[:10]}")
    return expected


def verified_snapshot(root, destination, manifest):
    root = Path(root).resolve(strict=True)
    destination = Path(destination).absolute()
    if destination.exists() or destination.is_symlink() or destination.resolve() == root or root in destination.resolve().parents:
        raise ValueError("Snapshot requires a new directory outside source tree")
    names = tracked_distribution(root, manifest)
    destination.mkdir()
    try:
        for name in sorted(names):
            parts = name.split("/")
            if any(part in {"", ".", ".."} for part in parts) or "\\" in name or ":" in name:
                raise ValueError(f"Unsafe manifest path: {name}")
            source = root
            for part in parts:
                source /= part
                if source.is_symlink():
                    raise ValueError(f"Symlink in source: {name}")
            if not source.is_file():
                raise ValueError(f"Missing file: {name}")
            target = destination.joinpath(*parts)
            target.parent.mkdir(parents=True, exist_ok=True)
            with source.open("rb") as stream, target.open("xb") as out:
                digest = hashlib.sha256()
                for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                    digest.update(chunk)
                    out.write(chunk)
            if digest.hexdigest() != manifest["files"][name]:
                raise ValueError(f"Manifest mismatch: {name}")
    except BaseException:
        shutil.rmtree(destination)
        raise
    print(f"Verified clean installation snapshot: {len(names)} files")
    return destination


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=Path)
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    manifest = json.loads(Path(__file__).with_name("manifest.json").read_text(encoding="utf-8"))
    verified_snapshot(args.root, args.destination, manifest)


if __name__ == "__main__":
    main()
