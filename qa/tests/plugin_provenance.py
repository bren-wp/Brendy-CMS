#!/usr/bin/env python3
"""Regression tests for the pinned optional plugin supply chain."""
import hashlib
from pathlib import Path
import sys
import tempfile
import unittest
import zipfile

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "staging"))
from plugin_provenance import PACKAGES, PINNED_SHA256, verify_pinned


class ProvenanceTests(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.archive = Path(temp.name) / "fixture.zip"

    def write(self, extra=None):
        with zipfile.ZipFile(self.archive, "w") as archive:
            archive.writestr("fixture/main.php", "<?php\n/*\nVersion: 1.2.3\n*/\n")
            if extra:
                archive.writestr(extra, "test")
        return hashlib.sha256(self.archive.read_bytes()).hexdigest()

    def test_exact_pinned_archive(self):
        digest = self.write()
        self.assertEqual(verify_pinned(self.archive, "fixture/main.php", "1.2.3", digest), digest)

    def test_wrong_digest(self):
        self.write()
        with self.assertRaises(ValueError):
            verify_pinned(self.archive, "fixture/main.php", "1.2.3", "0" * 64)

    def test_wrong_version(self):
        digest = self.write()
        with self.assertRaises(ValueError):
            verify_pinned(self.archive, "fixture/main.php", "1.2.4", digest)

    def test_unsafe_path_even_with_matching_digest(self):
        digest = self.write("fixture/../unsafe.php")
        with self.assertRaises(ValueError):
            verify_pinned(self.archive, "fixture/main.php", "1.2.3", digest)

    def test_every_package_has_a_pin(self):
        self.assertEqual(set(PINNED_SHA256), {row[0] for row in PACKAGES})
        for digest in PINNED_SHA256.values():
            self.assertRegex(digest, r"^[0-9a-f]{64}$")


if __name__ == "__main__":
    unittest.main()
