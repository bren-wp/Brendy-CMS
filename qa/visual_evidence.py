#!/usr/bin/env python3
"""Independent inventory and content verification of disposable staging captures."""
import argparse
import hashlib
import json
from pathlib import Path
import re
from PIL import Image, ImageChops

SCREENS = ("overview", "studio", "pages", "posts", "media", "themes", "plugins", "shop",
           "categories", "tags", "settings", "reading", "permalinks", "seo", "security", "updates",
           "access-login", "access-register", "access-recovery")
VIEWPORTS = ((1600, 1000), (1280, 800), (768, 1024), (390, 844))
EXPECTED = {f"{screen}-{width}x{height}.png": (screen, width, height)
            for screen in SCREENS for width, height in VIEWPORTS}


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("Duplicate JSON key")
        result[key] = value
    return result


def read_regular(path, maximum):
    if path.is_symlink() or not path.is_file() or not 0 < path.stat().st_size <= maximum:
        raise ValueError("Missing or unsafe visual evidence file")
    return path.read_bytes()


def verify(directory, source_sha, distribution_digest):
    root = Path(directory)
    if root.is_symlink() or not root.is_dir():
        raise ValueError("Invalid visual evidence directory")
    if not re.fullmatch(r"[a-f0-9]{40}", source_sha) or not re.fullmatch(r"[a-f0-9]{64}", distribution_digest):
        raise ValueError("Invalid source or distribution identity")
    if {p.name for p in root.iterdir()} != set(EXPECTED) | {"screenshots.json"}:
        raise ValueError("Unexpected or missing screenshot inventory")
    raw = read_regular(root / "screenshots.json", 65536)
    manifest = json.loads(raw, object_pairs_hook=unique_object)
    if (not isinstance(manifest, dict) or set(manifest) != {"kind", "reference_comparison", "screenshots"}
            or manifest["kind"] != "disposable-real-staging" or manifest["reference_comparison"] is not False
            or not isinstance(manifest["screenshots"], list) or len(manifest["screenshots"]) != len(EXPECTED)):
        raise ValueError("Invalid screenshot manifest")
    seen = set()
    for entry in manifest["screenshots"]:
        if not isinstance(entry, dict) or set(entry) != {"file", "screen", "width", "height", "sha256"}:
            raise ValueError("Invalid screenshot entry")
        name = entry["file"]
        if not isinstance(name, str) or name not in EXPECTED or name in seen:
            raise ValueError("Unexpected or duplicated screenshot name")
        screen, width, height = EXPECTED[name]
        if (entry["screen"] != screen or type(entry["width"]) is not int or type(entry["height"]) is not int
                or (entry["width"], entry["height"]) != (width, height)):
            raise ValueError("Incorrect screenshot metadata")
        data = read_regular(root / name, 12 * 1024 * 1024)
        if hashlib.sha256(data).hexdigest() != entry["sha256"]:
            raise ValueError("Screenshot SHA-256 mismatch")
        from io import BytesIO
        with Image.open(BytesIO(data), formats=["PNG"]) as image:
            if image.size != (width, height) or getattr(image, "n_frames", 1) != 1:
                raise ValueError("Incorrect screenshot geometry or frames")
            image.verify()
        with Image.open(BytesIO(data), formats=["PNG"]) as image:
            image.load()
        seen.add(name)
    if seen != set(EXPECTED):
        raise ValueError("Incomplete screenshot inventory")
    return {"kind": "verified-disposable-capture-inventory", "source_sha": source_sha,
            "distribution_digest": distribution_digest, "screenshot_count": len(seen),
            "manifest_sha256": hashlib.sha256(raw).hexdigest(), "reference_comparison": False}


# Only comparable screen states are mapped. A studio overview is not the
# full inline editor, and the optional shop has no supplied original reference.
REFERENCE_SCREENS = {
    1: "access-login", 2: "access-register", 3: "access-recovery",
    5: "overview", 8: "posts", 11: "categories", 12: "tags", 13: "pages",
    17: "media", 27: "themes", 35: "plugins", 44: "seo", 47: "security",
    53: "settings", 54: "reading", 56: "permalinks", 58: "updates",
}


def compare_references(directory, references):
    root, refs = Path(directory), Path(references)
    rows = json.loads(read_regular(refs / "manifest.json", 65536), object_pairs_hook=unique_object)
    if not isinstance(rows, list) or len(rows) != 60:
        raise ValueError("Expected 60 original references")
    results = []
    for number, row in enumerate(rows, 1):
        name = row["datoteka"]
        if (row["broj"] != number
                or not re.fullmatch(r"[0-9]{2}-[a-z-]+/[0-9]{2}-[a-z-]+\.png", name)
                or not name.split("/")[1].startswith(f"{number:02d}-")):
            raise ValueError("Invalid reference identity")
        reference = refs / name
        if reference.parent.is_symlink():
            raise ValueError("Unsafe reference parent")
        data = read_regular(reference, 12 * 1024 * 1024)
        if hashlib.sha256(data).hexdigest() != row["sha256"]:
            raise ValueError("Reference SHA-256 mismatch")
        with Image.open(reference, formats=["PNG"]) as source:
            if source.size != (1600, 1000):
                raise ValueError("Reference geometry mismatch")
            source.verify()
        screen = REFERENCE_SCREENS.get(number)
        item = {"reference": name, "status": "not_captured"}
        if screen is not None:
            filename = f"{screen}-1600x1000.png"
            with Image.open(reference, formats=["PNG"]) as source, Image.open(root / filename, formats=["PNG"]) as capture:
                if capture.size != source.size:
                    raise ValueError("Capture geometry differs from original")
                difference = ImageChops.difference(source.convert("RGB"), capture.convert("RGB"))
                # A pixel differs if any RGB channel is nonzero. Count once, without
                # Python-level iteration or the deprecated Pillow getdata API.
                red, green, blue = difference.split()
                maximum = ImageChops.lighter(ImageChops.lighter(red, green), blue)
                changed = source.width * source.height - maximum.histogram()[0]
                item.update(capture=filename, changed_pixels=changed, total_pixels=1600000,
                            status="exact_match" if changed == 0 else "different")
        results.append(item)
    exact = sum(item["status"] == "exact_match" for item in results)
    compared = sum(item["status"] != "not_captured" for item in results)
    return {"reference_count": len(results), "compared": compared, "exact_matches": exact,
            "not_captured": len(results) - compared, "all_pixel_perfect": exact == 60,
            "method": "same-size decoded RGB pixel equality; no scaling or tolerance",
            "results": results}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    parser.add_argument("source_sha")
    parser.add_argument("distribution_digest")
    args = parser.parse_args()
    receipt = verify(args.directory, args.source_sha, args.distribution_digest)
    with (args.directory / "verified-evidence.json").open("x", encoding="utf-8") as target:
        json.dump(receipt, target, indent=2)
        target.write("\n")
    report = compare_references(args.directory, Path(__file__).with_name("references") / "brendy-cms")
    report.update(source_sha=args.source_sha, distribution_digest=args.distribution_digest)
    with (args.directory / "reference-comparison.json").open("x", encoding="utf-8") as target:
        json.dump(report, target, indent=2)
        target.write("\n")
    print("VISUAL EVIDENCE: independently verified", receipt["screenshot_count"], "PNG files.")
    print("REFERENCE COMPARISON:", report["exact_matches"], "/ 60 exact;",
          report["compared"], "compared;", report["not_captured"], "not captured.")
    # Development evidence is not a stable-release acceptance gate. Never
    # convert a partial or different capture into an acceptance claim.


if __name__ == "__main__":
    main()
