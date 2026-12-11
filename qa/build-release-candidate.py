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

HERE = pathlib.Path(__file__).resolve().parent
EXCLUDED = {"BRENDY-VERIFIKACIJA.md"}
FORBIDDEN_PARTS = {".git", ".github", ".env", "qa", "test", "tests", "node_modules"}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def build(root, output, manifest):
    version = manifest["version"]
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Invalid Brendy version")
    workspace = (root / "wp-content/mu-plugins/brendy-cms/workspace.php").read_text(encoding="utf-8")
    if f"const BRENDY_DISTRIBUTION_VERSION = '{version}';" not in workspace:
        raise ValueError("Manifest and distribution versions differ")
    expected = manifest["files"]
    tracked = subprocess.check_output(
        ["git", "-C", str(root.parent), "ls-files", "-z", "--", root.name]
    ).decode("utf-8").split("\0")
    tracked = {name.split("/", 1)[1] for name in tracked if name}
    if tracked != set(expected):
        raise ValueError("Tracked installation files do not match the manifest")
    output.mkdir(parents=True, exist_ok=True)
    package = output / f"Brendy-CMS-{version}-development-hr.zip"
    checksum = package.with_suffix(".zip.sha256")
    if package.exists() or checksum.exists():
        raise FileExistsError("Refusing to overwrite an existing candidate")
    included = {name: value for name, value in expected.items() if name not in EXCLUDED}
    required = {"index.php", "wp-admin/install.php", "wp-includes/version.php", "license.txt", "wp-content/mu-plugins/brendy-cms.php"}
    if not required <= included.keys():
        raise ValueError("Incomplete installation package")
    try:
        with zipfile.ZipFile(package, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
            for name, want in sorted(included.items()):
                parts = name.split("/")
                if any(part in {"", ".", ".."} or part.lower() in FORBIDDEN_PARTS for part in parts) or "\\" in name:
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
        with checksum.open("x", encoding="ascii") as file:
            file.write(f"{digest(package.read_bytes())}  {package.name}\n")
    except Exception:
        package.unlink(missing_ok=True)
        checksum.unlink(missing_ok=True)
        raise
    print(f"Verified development candidate: {package} ({len(included)} files)")
    print(checksum.read_text(encoding="ascii").strip())
    return package


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=pathlib.Path)
    parser.add_argument("output", type=pathlib.Path)
    args = parser.parse_args()
    try:
        root = args.root.resolve(strict=True)
        output = args.output.resolve()
        if output == root or root in output.parents:
            raise ValueError("Output must be outside the public web root")
        manifest = json.loads((HERE / "manifest.json").read_text(encoding="utf-8"))
        build(root, output, manifest)
    except (OSError, ValueError, KeyError, subprocess.CalledProcessError, zipfile.BadZipFile) as error:
        print(f"Candidate packaging failed: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
