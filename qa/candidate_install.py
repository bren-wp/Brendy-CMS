"""Verify and extract the exact generated Brendy installation candidate for staging."""
import hashlib
import pathlib
import re
import shutil
import stat
import zipfile
from commerce_distribution import candidate_members

EXCLUDED = {"BRENDY-VERIFIKACIJA.md"}


def file_digest(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def extract_candidate(package, destination, manifest, bundled=None):
    package = pathlib.Path(package)
    destination = pathlib.Path(destination)
    version = manifest["version"]
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Invalid candidate version")
    if package.name != f"Brendy-CMS-{version}-development-hr.zip":
        raise ValueError("Unexpected candidate filename")
    checksum = package.with_suffix(".zip.sha256")
    if package.is_symlink() or checksum.is_symlink():
        raise ValueError("Symlink candidate or checksum")
    expected = {name: digest for name, digest in candidate_members(manifest, bundled).items() if name not in EXCLUDED}
    if checksum.read_text(encoding="ascii") != f"{file_digest(package)}  {package.name}\n":
        raise ValueError("Candidate SHA-256 mismatch")
    with zipfile.ZipFile(package) as archive:
        members = archive.infolist()
        if len(members) != len(expected) or {member.filename for member in members} != set(expected):
            raise ValueError("Candidate member set mismatch")
        for member in members:
            name = member.filename
            mode = (member.external_attr >> 16) & 0xFFFF
            if (member.is_dir() or any(part in {"", ".", ".."} for part in name.split("/"))
                    or "\\" in name or ":" in name or stat.S_IFMT(mode) not in (0, stat.S_IFREG)):
                raise ValueError(f"Unsafe candidate member: {name}")
        # Exclusive destination ownership: never remove existing data on failure.
        destination.mkdir()
        try:
            for member in members:
                path = destination.joinpath(*member.filename.split("/"))
                path.parent.mkdir(parents=True, exist_ok=True)
                digest = hashlib.sha256()
                with archive.open(member) as source, path.open("xb") as target:
                    for chunk in iter(lambda: source.read(1024 * 1024), b""):
                        digest.update(chunk)
                        target.write(chunk)
                if digest.hexdigest() != expected[member.filename]:
                    raise ValueError(f"Candidate member SHA-256 mismatch: {member.filename}")
        except BaseException:
            shutil.rmtree(destination)
            raise
    print(f"Verified and extracted installation candidate: {len(expected)} files")
