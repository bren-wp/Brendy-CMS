#!/usr/bin/env python3
"""Offline regression tests for official core comparison."""
import base64
import hashlib
import importlib.util
import pathlib
import tempfile
import unittest
import zipfile

SPEC = importlib.util.spec_from_file_location("official_core", pathlib.Path(__file__).parents[1] / "verify-official-core.py")
CORE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CORE)


class OfficialCoreTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base = pathlib.Path(self.temp.name)
        self.root = base / "cms"
        self.root.mkdir()
        self.archive = base / "official.zip"
        self.files = {
            "wp-includes/version.php": b"<?php\n$wp_version = '7.2';\n$wp_local_package = 'hr';\n",
            "wp-admin/admin.php": b"admin",
            "wp-activate.php": b"activate",
            "wp-login.php": b"login",
            "license.txt": b"license",
        }
        with zipfile.ZipFile(self.archive, "w") as archive:
            for name, content in self.files.items():
                target = self.root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(content)
                archive.writestr("wordpress/" + name, content)
            archive.writestr("wordpress/wp-content/index.php", "bundled content")

    def test_missing_readme_recovery_preserves_exact_bytes(self):
        content = "Službeni README\r\n".encode("utf-8")
        with zipfile.ZipFile(self.archive, "a") as archive:
            archive.writestr("wordpress/readme.html", content)
        digest, encoded = CORE.missing_readme_recovery(self.archive)
        self.assertEqual(base64.b64decode(encoded), content)
        self.assertEqual(digest, hashlib.sha256(content).hexdigest())
        self.assertIn(("missing or symlink", "readme.html"), CORE.compare(self.root, self.archive)[1])

    def test_missing_readme_recovery_rejects_oversized_member(self):
        with zipfile.ZipFile(self.archive, "a") as archive:
            archive.writestr("wordpress/readme.html", b"x" * (64 * 1024 + 1))
        with self.assertRaises(ValueError):
            CORE.missing_readme_recovery(self.archive)

    def test_equal_with_brendy_extension(self):
        (self.root / "brendy-update.php").write_bytes(b"extension")
        self.assertEqual(CORE.identity(self.root), ("7.2", "hr"))
        self.assertEqual(CORE.compare(self.root, self.archive), (5, []))

    def test_modified_missing_and_unexpected(self):
        (self.root / "wp-activate.php").write_bytes(b"404")
        (self.root / "wp-login.php").unlink()
        (self.root / "wp-admin/brendy-install.php").write_bytes(b"extension")
        (self.root / "unexpected.php").write_bytes(b"extension")
        _, issues = CORE.compare(self.root, self.archive)
        self.assertCountEqual(issues, [
            ("modified", "wp-activate.php"),
            ("missing or symlink", "wp-login.php"),
            ("unexpected core entry", "wp-admin/brendy-install.php"),
            ("unexpected root PHP", "unexpected.php"),
        ])

    def test_symlink_rejected_even_with_matching_bytes(self):
        target = self.root / "wp-login.php"
        original = self.root / "login-copy"
        target.rename(original)
        target.symlink_to(original)
        self.assertIn(("missing or symlink", "wp-login.php"), CORE.compare(self.root, self.archive)[1])

    def test_archive_path_traversal_rejected(self):
        with zipfile.ZipFile(self.archive, "a") as archive:
            archive.writestr("wordpress/../unsafe.php", "bad")
        with self.assertRaises(ValueError):
            CORE.compare(self.root, self.archive)

    def test_incomplete_archive_rejected(self):
        with zipfile.ZipFile(self.archive, "w") as archive:
            archive.writestr("wordpress/wp-login.php", "login")
        with self.assertRaises(ValueError):
            CORE.compare(self.root, self.archive)


if __name__ == "__main__":
    unittest.main()
