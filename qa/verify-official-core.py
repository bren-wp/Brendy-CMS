#!/usr/bin/env python3
"""Compare the bundled core with an independently obtained official localized ZIP."""
import argparse
import base64
import hashlib
import pathlib
import re
import sys
import tempfile
import urllib.request
import zipfile

MAX_ARCHIVE_BYTES = 128 * 1024 * 1024
MAX_MEMBER_BYTES = 64 * 1024 * 1024
CORE_DIRS = {"wp-admin", "wp-includes"}
# Brendy's separately named entry point is not a WordPress core file.
CUSTOM_ROOT_PHP = {"brendy-update.php"}


def identity(root):
    data = (root / "wp-includes/version.php").read_text(encoding="utf-8")
    version = re.search(r"(?m)^\$wp_version = '([0-9]+\.[0-9]+(?:\.[0-9]+)?)';$", data)
    locale = re.search(r"(?m)^\$wp_local_package = '([A-Za-z_]+)';$", data)
    if not version or not locale or locale.group(1) != "hr":
        raise ValueError("Expected an explicit stable WordPress version and Croatian locale (hr)")
    return version.group(1), locale.group(1)


def sha256(stream):
    digest = hashlib.sha256()
    for chunk in iter(lambda: stream.read(1024 * 1024), b""):
        digest.update(chunk)
    return digest.hexdigest()


def download(version, locale, path):
    url = f"https://hr.wordpress.org/wordpress-{version}-{locale}.zip"
    request = urllib.request.Request(url, headers={"User-Agent": "Brendy-CMS-Core-Integrity/1"})
    with urllib.request.urlopen(request, timeout=60) as response, path.open("wb") as target:
        # Only trust the official localized release endpoint, not arbitrary redirects.
        if response.geturl() != url:
            raise ValueError("Unexpected redirect from official archive URL")
        total = 0
        while chunk := response.read(1024 * 1024):
            total += len(chunk)
            if total > MAX_ARCHIVE_BYTES:
                raise ValueError("Official archive exceeds size limit")
            target.write(chunk)
    print(f"Official archive: {url}")
    with path.open("rb") as stream:
        print("Official ZIP SHA-256:", sha256(stream))


def compare(root, archive):
    expected = {}
    seen = set()
    with zipfile.ZipFile(archive) as source:
        for member in source.infolist():
            name = member.filename
            parts = name.rstrip("/").split("/")
            if not parts or parts[0] != "wordpress" or any(p in {"", ".", ".."} for p in parts) or "\\" in name:
                raise ValueError(f"Unexpected archive path: {name}")
            if member.is_dir():
                continue
            if len(parts) < 2 or name in seen:
                raise ValueError(f"Duplicate or malformed archive entry: {name}")
            seen.add(name)
            if parts[1] == "wp-content":
                continue
            if member.file_size > MAX_MEMBER_BYTES:
                raise ValueError(f"Oversized archive entry: {name}")
            relative = "/".join(parts[1:])
            with source.open(member) as stream:
                expected[relative] = sha256(stream)
    required = {"wp-includes/version.php", "wp-activate.php", "wp-login.php", "wp-admin/admin.php"}
    if not required <= expected.keys():
        raise ValueError("Archive is not a complete WordPress core distribution")
    issues = []
    for name, digest in sorted(expected.items()):
        path = root
        for part in name.split("/"):
            path = path / part
            if path.is_symlink():
                break
        if path.is_symlink() or not path.is_file():
            issues.append(("missing or symlink", name))
            continue
        with path.open("rb") as stream:
            if sha256(stream) != digest:
                issues.append(("modified", name))
    for directory in sorted(CORE_DIRS):
        base = root / directory
        if base.is_symlink():
            issues.append(("symlink directory", directory))
            continue
        for path in sorted(base.rglob("*")):
            if (path.is_file() or path.is_symlink()) and path.relative_to(root).as_posix() not in expected:
                issues.append(("unexpected core entry", path.relative_to(root).as_posix()))
    for path in sorted(root.glob("*.php")):
        if path.name not in expected and path.name not in CUSTOM_ROOT_PHP:
            issues.append(("unexpected root PHP", path.name))
    return len(expected), issues


def missing_readme_recovery(archive):
    """Return only the public upstream readme bytes, bounded for CI log transport."""
    with zipfile.ZipFile(archive) as source:
        member = source.getinfo("wordpress/readme.html")
        if member.is_dir() or not 0 < member.file_size <= 64 * 1024:
            raise ValueError("Unexpected official readme size")
        content = source.read(member)
    return hashlib.sha256(content).hexdigest(), base64.b64encode(content).decode("ascii")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=pathlib.Path)
    parser.add_argument("--archive", type=pathlib.Path, help="Local archive for isolated regression testing only")
    parser.add_argument("--report-missing-readme", action="store_true", help="Report exact public upstream readme bytes for source restoration; never changes the verification result")
    args = parser.parse_args()
    try:
        if args.root.is_symlink():
            raise ValueError("Source root must not be a symlink")
        root = args.root.resolve(strict=True)
        version, locale = identity(root)
        print(f"WordPress {version}, locale {locale}")
        with tempfile.TemporaryDirectory(prefix="brendy-upstream-") as tmp:
            archive = args.archive or pathlib.Path(tmp) / "official.zip"
            if args.archive is None:
                download(version, locale, archive)
            else:
                print("Local fixture; not proof of official release identity.")
            count, issues = compare(root, archive)
            if args.report_missing_readme and args.archive is None and ("missing or symlink", "readme.html") in issues:
                digest, encoded = missing_readme_recovery(archive)
                print("Official public readme SHA-256:", digest)
                print("Official public readme base64:", encoded)
        for kind, name in issues:
            print(f"{kind}: {name}")
        print(f"Core files compared: {count}; differences: {len(issues)}")
        return 1 if issues else 0
    except (OSError, ValueError, zipfile.BadZipFile, RuntimeError) as error:
        print(f"Core verification failed: {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
