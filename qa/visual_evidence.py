#!/usr/bin/env python3
"""Independent inventory and content verification of disposable staging captures."""
import argparse
import hashlib
import json
from pathlib import Path
import re
from PIL import Image

SCREENS = ("overview", "studio", "pages", "posts", "media", "themes", "plugins", "shop")
VIEWPORTS = ((1280, 800), (768, 1024), (390, 844))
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
    print("VISUAL EVIDENCE: independently verified", receipt["screenshot_count"],
          "PNG files; original reference comparison not performed.")


if __name__ == "__main__":
    main()
