"""Build-time integration of the unchanged, verified official commerce package."""
import hashlib
from pathlib import Path
from staging.commerce_fixture import prepare_commerce

PREFIX = "wp-content/plugins/"


def commerce_files(archive, expected_sha256, target):
    """Return exact installation paths and source paths from a verified archive."""
    target = Path(target)
    target.mkdir()  # Never reuse or overwrite an existing extraction directory.
    plugin = prepare_commerce(Path(archive), expected_sha256, target)
    files = {}
    for path in sorted(plugin.rglob("*")):
        if path.is_symlink():
            raise ValueError("Symlink in commerce distribution")
        if path.is_file():
            name = PREFIX + path.relative_to(target).as_posix()
            with path.open("rb") as stream:
                files[name] = (path, hashlib.file_digest(stream, "sha256").hexdigest())
    if PREFIX + "woocommerce/woocommerce.php" not in files:
        raise ValueError("Commerce distribution entry point missing")
    return files


def candidate_members(manifest, bundled=None):
    """Extend the source manifest without permitting any source-file replacement."""
    expected = dict(manifest["files"])
    for name, (_, digest) in (bundled or {}).items():
        if not name.startswith(PREFIX + "woocommerce/") or name in expected:
            raise ValueError("Invalid or colliding bundled commerce path")
        expected[name] = digest
    return expected
