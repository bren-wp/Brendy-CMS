#!/usr/bin/env python3
"""Build a verified, root-installable Brendy development candidate, not a release."""
import argparse
import hashlib
import json
import pathlib
import re
import subprocess
import sys
import zipfile
import tempfile
from commerce_distribution import commerce_files, candidate_members
from source_layout import tracked_distribution

HERE = pathlib.Path(__file__).resolve().parent
EXCLUDED = {"BRENDY-VERIFIKACIJA.md"}
FORBIDDEN_PARTS = {".git", ".github", ".env", "qa", "test", "tests", "node_modules"}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def build(root, output, manifest, bundled=None):
    version = manifest["version"]
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Invalid Brendy version")
    workspace = (root / "wp-content/mu-plugins/brendy-cms/workspace.php").read_text(encoding="utf-8")
    if f"const BRENDY_DISTRIBUTION_VERSION = '{version}';" not in workspace:
        raise ValueError("Manifest and distribution versions differ")
    tracked_distribution(root, manifest)
    output.mkdir(parents=True, exist_ok=True)
    package = output / f"Brendy-CMS-{version}-development-hr.zip"
    checksum = package.with_suffix(".zip.sha256")
    metadata = output / "distribution-manifest.json"
    sums = output / "SHA256SUMS.txt"
    for path in (package, checksum, metadata, sums):
        if path.exists() or path.is_symlink():
            raise FileExistsError("Refusing to overwrite an existing candidate")
    bundled = bundled or {}
    included = {name: value for name, value in candidate_members(manifest, bundled).items() if name not in EXCLUDED}
    required = {"index.php", "wp-admin/install.php", "wp-includes/version.php", "license.txt", "wp-content/mu-plugins/brendy-cms.php"}
    if not required <= included.keys():
        raise ValueError("Incomplete installation package")
    created = []
    try:
        with zipfile.ZipFile(package, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
            created.append(package)
            for name, want in sorted(included.items()):
                parts = name.split("/")
                if any(part in {"", ".", ".."} for part in parts) or "\\" in name or ":" in name:
                    raise ValueError(f"Forbidden distribution entry: {name}")
                if name in bundled:
                    # Preserve every byte of the verified upstream plugin, including licenses.
                    path = bundled[name][0]
                    if path.is_symlink() or not path.is_file():
                        raise ValueError(f"Invalid bundled source: {name}")
                else:
                    if any(part.lower() in FORBIDDEN_PARTS for part in parts):
                        raise ValueError(f"Forbidden distribution entry: {name}")
                    path = root
                    for part in parts:
                        path /= part
                        if path.is_symlink():
                            raise ValueError(f"Symlink not permitted: {name}")
                data = path.read_bytes()
                if digest(data) != want:
                    raise ValueError(f"Manifest mismatch: {name}")
                info = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
                info.create_system = 3
                info.external_attr = 0o100644 << 16
                archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
        with zipfile.ZipFile(package) as archive:
            if len(archive.namelist()) != len(included) or set(archive.namelist()) != set(included) or archive.testzip() is not None:
                raise ValueError("ZIP content or CRC verification failed")
            for name, want in included.items():
                if digest(archive.read(name)) != want:
                    raise ValueError(f"ZIP entry checksum mismatch: {name}")
        package_hash = digest(package.read_bytes())
        with checksum.open("x", encoding="ascii") as file:
            created.append(checksum)
            file.write(f"{package_hash}  {package.name}\n")
        release_manifest = {
            "schema": 1,
            "version": version,
            "channel": "development",
            "package_type": "FULL",
            "filename": package.name,
            "sha256": package_hash,
            "size_bytes": package.stat().st_size,
            "file_count": len(included),
            "files": included,
        }
        with metadata.open("x", encoding="utf-8", newline="\n") as file:
            created.append(metadata)
            file.write(json.dumps(release_manifest, ensure_ascii=False, sort_keys=True, indent=2) + "\n")
        with sums.open("x", encoding="ascii") as file:
            created.append(sums)
            file.write(f"{package_hash}  {package.name}\n")
            file.write(f"{digest(metadata.read_bytes())}  {metadata.name}\n")
    except Exception:
        for path in reversed(created):
            path.unlink(missing_ok=True)
        raise
    print(f"Verified development candidate: {package} ({len(included)} files)")
    print(checksum.read_text(encoding="ascii").strip())
    return package


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=pathlib.Path)
    parser.add_argument("output", type=pathlib.Path)
    parser.add_argument("--commerce-zip", type=pathlib.Path)
    parser.add_argument("--commerce-sha256")
    args = parser.parse_args()
    if bool(args.commerce_zip) != bool(args.commerce_sha256):
        parser.error("Commerce ZIP and SHA-256 must be supplied together")
    try:
        root = args.root.resolve(strict=True)
        output = args.output.resolve()
        if output == root or root in output.parents:
            raise ValueError("Output must be outside the public web root")
        manifest = json.loads((HERE / "manifest.json").read_text(encoding="utf-8"))
        with tempfile.TemporaryDirectory(prefix="brendy-bundle-") as temp:
            bundled = commerce_files(args.commerce_zip, args.commerce_sha256, pathlib.Path(temp) / "commerce") if args.commerce_zip else None
            build(root, output, manifest, bundled)
    except (OSError, ValueError, KeyError, subprocess.CalledProcessError, zipfile.BadZipFile) as error:
        print(f"Candidate packaging failed: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
