#!/usr/bin/env python3
"""Negative and positive tests for the visual evidence gate."""
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
import sys
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from visual_evidence import EXPECTED, verify


class VisualEvidenceTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        rows = []
        for name, (screen, width, height) in EXPECTED.items():
            path = self.root / name
            Image.new("RGB", (width, height), (12, 70, 90)).save(path)
            rows.append(dict(file=name, screen=screen, width=width, height=height,
                             sha256=hashlib.sha256(path.read_bytes()).hexdigest()))
        self.manifest = dict(kind="disposable-real-staging", reference_comparison=False,
                             screenshots=rows)
        self.write()

    def write(self):
        (self.root / "screenshots.json").write_text(json.dumps(self.manifest), encoding="utf-8")

    def verify(self):
        return verify(self.root, "a" * 40, "b" * 64)

    def test_complete_inventory(self):
        receipt = self.verify()
        self.assertEqual(receipt["screenshot_count"], 24)
        self.assertFalse(receipt["reference_comparison"])
        self.assertEqual(receipt["source_sha"], "a" * 40)

    def test_duplicate_entry(self):
        self.manifest["screenshots"][-1] = self.manifest["screenshots"][0]
        self.write()
        with self.assertRaises(ValueError):
            self.verify()

    def test_missing_image(self):
        (self.root / next(iter(EXPECTED))).unlink()
        with self.assertRaises(ValueError):
            self.verify()

    def test_extra_file(self):
        (self.root / "unexpected.txt").write_text("extra")
        with self.assertRaises(ValueError):
            self.verify()

    def test_changed_bytes(self):
        path = self.root / next(iter(EXPECTED))
        path.write_bytes(path.read_bytes() + b"changed")
        with self.assertRaises(ValueError):
            self.verify()

    def test_forged_hash_wrong_dimensions(self):
        row = self.manifest["screenshots"][0]
        path = self.root / row["file"]
        Image.new("RGB", (1, 1)).save(path)
        row["sha256"] = hashlib.sha256(path.read_bytes()).hexdigest()
        self.write()
        with self.assertRaises(ValueError):
            self.verify()

    def test_symlink(self):
        path = self.root / next(iter(EXPECTED))
        path.unlink()
        path.symlink_to(self.root / "screenshots.json")
        with self.assertRaises(ValueError):
            self.verify()

    def test_duplicate_json_key(self):
        path = self.root / "screenshots.json"
        path.write_text(path.read_text().replace('"kind":', '"kind":"spoof","kind":', 1))
        with self.assertRaises(ValueError):
            self.verify()

    def test_false_reference_claim(self):
        self.manifest["reference_comparison"] = True
        self.write()
        with self.assertRaises(ValueError):
            self.verify()


if __name__ == "__main__":
    unittest.main()
