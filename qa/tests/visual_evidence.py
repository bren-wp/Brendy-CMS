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
from visual_evidence import EXPECTED, REFERENCE_SCREENS, compare_references, verify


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
        self.assertEqual(receipt["screenshot_count"], 64)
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

    def test_reference_comparison_never_claims_uncaptured_states(self):
        refs = self.root / "references"
        refs.mkdir()
        rows = []
        for number in range(1, 61):
            folder = refs / "01-fixture"
            folder.mkdir(exist_ok=True)
            file = folder / f"{number:02d}-fixture.png"
            Image.new("RGB", (1600, 1000), (12, 70, 90)).save(file)
            rows.append({"broj": number, "datoteka": f"01-fixture/{file.name}",
                         "sha256": hashlib.sha256(file.read_bytes()).hexdigest()})
        (refs / "manifest.json").write_text(json.dumps(rows), encoding="utf-8")
        report = compare_references(self.root, refs)
        self.assertEqual(report["compared"], len(REFERENCE_SCREENS))
        self.assertEqual(report["exact_matches"], len(REFERENCE_SCREENS))
        self.assertEqual(report["not_captured"], 60 - len(REFERENCE_SCREENS))
        self.assertFalse(report["all_pixel_perfect"])
        Image.new("RGB", (1600, 1000), (12, 70, 91)).save(self.root / "overview-1600x1000.png")
        report = compare_references(self.root, refs)
        self.assertEqual(report["exact_matches"], len(REFERENCE_SCREENS) - 1)
        self.assertEqual(report["results"][4]["changed_pixels"], 1600000)
        self.assertFalse(report["all_pixel_perfect"])
        # Channel-only changes and a multichannel change each count exactly once.
        image = Image.new("RGB", (1600, 1000), (12, 70, 90))
        image.putpixel((0, 0), (13, 70, 90))
        image.putpixel((1, 0), (12, 71, 90))
        image.putpixel((2, 0), (12, 70, 91))
        image.putpixel((3, 0), (13, 71, 91))
        image.save(self.root / "overview-1600x1000.png")
        report = compare_references(self.root, refs)
        self.assertEqual(report["results"][4]["changed_pixels"], 4)
        self.assertFalse(report["all_pixel_perfect"])
        (refs / rows[0]["datoteka"]).write_bytes(b"tampered")
        with self.assertRaises(ValueError):
            compare_references(self.root, refs)

    def test_false_reference_claim(self):
        self.manifest["reference_comparison"] = True
        self.write()
        with self.assertRaises(ValueError):
            self.verify()


if __name__ == "__main__":
    unittest.main()
